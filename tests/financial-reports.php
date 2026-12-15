<?php
declare(strict_types=1);

use App\Helpers\Database;
use App\Helpers\Rupiah;
use App\Repositories\ExpenseRepository;
use App\Repositories\InventoryAuditRepository;
use App\Repositories\InventoryRepository;
use App\Repositories\TransactionAuditRepository;
use App\Services\ExpenseService;
use App\Services\FinancialReportService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class FinancialReportFixture
{
    private const KEYS = [
        'jadwal_servis' => 'id_jadwal', 'pengeluaran' => 'id_pengeluaran', 'pembayaran' => 'id_pembayaran', 'alokasi_stok' => 'id_alokasi',
        'batch_stok' => 'id_batch', 'persediaan' => 'id_persediaan', 'riwayat_harga' => 'id_riwayat',
        'transaksi_detail' => 'id_detail', 'transaksi' => 'id_transaksi', 'jasa' => 'id_jasa',
        'sparepart' => 'id_sparepart', 'kendaraan' => 'id_kendaraan', 'pelanggan' => 'id_pelanggan',
    ];

    private array $ids = [];
    private int $part;
    private int $customer;
    private int $vehicle;
    private int $service;
    private array $batches = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly int $user,
        private readonly string $tag,
        private readonly bool $browser,
    ) {
    }

    public function prepare(int $wideExpenses = 1024, int $wideSales = 64): array
    {
        $this->customer = $this->insert('pelanggan', ['nama_pelanggan' => 'Dummy laporan', 'no_whatsapp' => '620000000001']);
        $this->vehicle = $this->insert('kendaraan', ['id_pelanggan' => $this->customer, 'no_polisi' => substr($this->tag, 0, 12),
            'merek' => 'Dummy', 'model' => 'Dummy']);
        $this->service = $this->insert('jasa', ['nama_jasa' => 'Dummy ' . $this->tag, 'harga' => '120.25']);
        $this->part = $this->part('A', '30.10', 4, 1);
        $inactive = $this->part('B', '5.50', 2, 0);

        $this->batches[] = $this->receipt($this->part, '2023-12-31 23:59:59', 10, 0, '10.25', '0.00');
        $this->batches[] = $this->receipt($this->part, '2024-01-01 00:00:00', 6, 0, '20.40', '10.25', 'tunai');
        $this->batches[] = $this->receipt($this->part, '2024-02-01 00:00:00', 5, 4, '30.10', '20.40', 'transfer');
        $this->receipt($inactive, '2024-01-02 09:00:00', 2, 2, '5.50', '0.00');

        $service = $this->transaction('S', '2024-01-10 09:00:00', '180.55', '170.55', 'lunas', [
            'jenis' => 'servis', 'id_pelanggan' => $this->customer, 'nama_pelanggan' => 'Dummy laporan',
            'id_kendaraan' => $this->vehicle, 'no_polisi' => substr($this->tag, 0, 12),
            'tipe_diskon' => 'nominal', 'nilai_diskon' => '10.00', 'diskon' => '10.00',
            'status_transaksi' => 'selesai', 'tanggal_selesai' => '2024-02-29 23:59:59',
        ]);
        $this->insert('transaksi_detail', ['id_transaksi' => $service, 'id_jasa' => $this->service,
            'tipe' => 'jasa', 'nama_item' => 'Dummy jasa', 'qty' => 1, 'harga' => '120.25', 'subtotal' => '120.25']);
        $item = $this->item($service, 3, '20.10', '60.30', '30.75');
        $this->allocate('2024-01-30 13:00:00', $item, 3, [[0, 3, '10.25', '30.75']]);
        $this->payment($service, '2024-01-31 23:59:59', '50.25', 'tunai', '10.00', '60.25');
        $this->payment($service, '2024-03-01 00:00:00', '120.30', 'transfer');

        $anonymous = $this->transaction('A', '2024-02-02 08:00:00', '120.40', '120.40', 'lunas',
            ['status_transaksi' => 'selesai', 'tanggal_selesai' => '2024-02-02 10:00:00']);
        $item = $this->item($anonymous, 8, '15.05', '120.40', '92.15');
        $this->payment($anonymous, '2024-02-02 09:00:00', '120.40');
        $this->allocate('2024-02-02 10:00:00', $item, 8, [[0, 7, '10.25', '71.75'], [1, 1, '20.40', '20.40']]);

        $credit = $this->transaction('C', '2024-02-03 08:00:00', '40.50', '40.50', 'belum_bayar',
            ['id_pelanggan' => $this->customer, 'nama_pelanggan' => 'Dummy laporan',
                'status_transaksi' => 'selesai', 'tanggal_selesai' => '2024-02-03 10:00:00']);
        $item = $this->item($credit, 1, '40.50', '40.50', '20.40');
        $this->allocate('2024-02-03 10:00:00', $item, 1, [[1, 1, '20.40', '20.40']]);

        $working = $this->transaction('W', '2024-02-04 08:00:00', '40.50', '40.50', 'sebagian');
        $this->item($working, 1, '40.50', '40.50');
        $this->payment($working, '2024-02-04 09:00:00', '10.05', 'transfer');

        $zero = $this->transaction('Z', '2024-02-05 08:00:00', '20.00', '0.00', 'lunas',
            ['tipe_diskon' => 'nominal', 'nilai_diskon' => '20.00', 'diskon' => '20.00',
                'status_transaksi' => 'selesai', 'tanggal_selesai' => '2024-02-05 10:00:00']);
        $item = $this->item($zero, 1, '20.00', '20.00', '20.40');
        $this->allocate('2024-02-05 10:00:00', $item, 1, [[1, 1, '20.40', '20.40']]);

        $partial = $this->cancel('P', '2024-01-10 10:00:00', '2024-02-07 11:30:00', '90.00', '30.35',
            'sebagian', 3, '30.00', '40.80');
        $this->payment($partial['id'], '2024-02-06 08:00:00', '70.75');
        [$origin] = $this->allocate('2024-02-06 10:00:00', $partial['detail'], 3, [[1, 3, '20.40', '61.20']]);
        $this->allocate('2024-02-07 11:30:00', $partial['detail'], 1, [[1, 1, '20.40', '20.40']], $origin);
        $this->payment($partial['id'], '2024-02-29 12:00:00', '10.10', 'transfer', kind: 'refund');
        $this->payment($partial['id'], '2024-03-02 12:00:00', '20.25', kind: 'refund');

        $unpaidRefund = $this->cancel('U', '2024-02-08 08:00:00', '2024-02-08 10:00:00', '70.00', '25.25', 'sebagian');
        $this->payment($unpaidRefund['id'], '2024-02-08 09:00:00', '25.25', 'transfer');
        $this->cancel('N', '2024-02-09 08:00:00', '2024-02-09 10:00:00', '70.00', '0.00', 'belum_bayar');
        $later = $this->cancel('F', '2024-02-10 08:00:00', '2024-03-03 10:00:00', '70.00', '12.25', 'sebagian');
        $this->payment($later['id'], '2024-02-10 09:00:00', '12.25');
        $this->payment($later['id'], '2024-03-03 12:00:00', '12.25', 'transfer', kind: 'refund');

        $this->allocate('2024-02-20 10:00:00', null, 2, [[1, 1, '20.40', '20.40'], [2, 1, '30.10', '30.10']]);
        $this->expense('2024-01-31 10:00:00', 'Air', '8.80', 'tunai');
        $edit = $this->expense('2024-02-01 00:00:00', 'Listrik', '11.15', 'transfer');
        $this->expense('2024-02-29 23:59:59', 'Listrik', '24.95', 'tunai');
        $this->expense('2024-02-12 10:00:00', 'Air', '3.30', 'tunai');

        // Separate activity periods keep the large totals out of the historical February fixture.
        $wideExpenseDate = $this->browser ? '2025-01-01 00:00:00' : '2091-01-01 00:00:00';
        for ($i = 0; $i < $wideExpenses; $i++) {
            $this->expense($wideExpenseDate, 'Kapasitas', '9999999999999.99', $i % 2 === 0 ? 'tunai' : 'transfer');
        }
        $this->expense($wideExpenseDate, 'Kapasitas', '0.01', 'transfer');
        $wideSalesDate = $this->browser ? '2025-02-01 00:00:00' : '2028-01-01 00:00:00';
        for ($i = 0; $i < $wideSales; $i++) {
            $date = $wideSalesDate;
            $amount = '9999999999999.99';
            $id = $this->transaction('B' . $i, $date, $amount, $amount, 'lunas', [
                'jenis' => 'servis', 'id_pelanggan' => $this->customer, 'nama_pelanggan' => 'Dummy laporan',
                'id_kendaraan' => $this->vehicle, 'no_polisi' => substr($this->tag, 0, 12),
                'status_transaksi' => 'selesai', 'tanggal_selesai' => $date,
            ]);
            $this->insert('transaksi_detail', ['id_transaksi' => $id, 'id_jasa' => $this->service,
                'tipe' => 'jasa', 'nama_item' => 'Dummy besar', 'qty' => 1, 'harga' => $amount, 'subtotal' => $amount]);
            $this->payment($id, $date, $amount, 'transfer');
        }
        return compact('service', 'anonymous', 'credit', 'working', 'zero', 'partial', 'inactive', 'edit');
    }

    public function cleanup(): void
    {
        foreach (self::KEYS as $table => $key) {
            $ids = array_reverse($this->ids[$table] ?? []);
            if ($table === 'alokasi_stok' && $ids !== []) {
                $this->query('DELETE FROM alokasi_stok WHERE id_alokasi_asal IS NOT NULL AND id_alokasi IN ('
                    . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
            }
            foreach (array_chunk($ids, 250) as $batch) {
                $this->query("DELETE FROM $table WHERE $key IN (" . implode(',', array_fill(0, count($batch), '?')) . ')', $batch);
            }
        }
    }

    public function prepareDashboardOperations(?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('2026-12-14', new DateTimeZone('Asia/Jakarta'));
        $this->part('EMPTY-', '0.00', 0, 1);
        $this->part('LOW-', '0.00', 5, 1);
        $this->part('INACTIVE-', '0.00', 0, 0);
        foreach (['07', '11', '12', '13', '14', '15', '16'] as $index => $suffix) {
            $customer = $this->insert('pelanggan', ['nama_pelanggan' => 'Dummy dashboard',
                'no_whatsapp' => $index === 4 ? '62000' : '62812345678' . $suffix]);
            $plate = 'BM 1' . $suffix . ' QA';
            $vehicle = $this->insert('kendaraan', ['id_pelanggan' => $customer, 'no_polisi' => $plate,
                'merek' => 'Dummy', 'model' => 'Dummy']);
            $source = $this->transaction('D' . $suffix, '2026-11-01 10:00:00', '0.00', '0.00', 'lunas', [
                'jenis' => 'servis', 'id_pelanggan' => $customer, 'nama_pelanggan' => 'Dummy dashboard',
                'id_kendaraan' => $vehicle, 'no_polisi' => $plate, 'status_transaksi' => 'selesai',
                'tanggal_selesai' => '2026-11-01 11:00:00',
            ]);
            $offset = ['-7 days', '+0 days', '+7 days', '+8 days', '+6 days', '-2 days', '-3 days'][$index];
            $target = $today->modify($offset)->format('Y-m-d');
            $this->insert('jadwal_servis', ['id_transaksi' => $source, 'interval_bulan' => 1,
                'tanggal_servis_berikutnya' => $target, 'status' => $index === 5 ? 'nonaktif' : 'aktif']);
            if ($index === 0) {
                $this->query('UPDATE pelanggan SET nama_pelanggan = ? WHERE id_pelanggan = ?', ['Dummy pemilik terkini', $customer]);
                $this->query('UPDATE kendaraan SET merek = ?, model = ? WHERE id_kendaraan = ?',
                    ['Dummy Motor', 'Model Terkini', $vehicle]);
            }
            if ($index === 6) {
                $this->query('UPDATE kendaraan SET id_pelanggan = ? WHERE id_kendaraan = ?', [$this->customer, $vehicle]);
            }
        }

        $date = '2026-12-13 10:00:00';
        $recent = [];
        for ($i = 0; $i < 6; $i++) {
            $recent[] = $this->transaction('Q' . $i, $date, '0.00', '0.00', 'lunas');
        }
        $recent[] = $this->transaction('QC', $date, '0.00', '0.00', 'lunas', ['status_transaksi' => 'batal',
            'tanggal_batal' => $date, 'alasan_batal' => 'Dummy']);
        $recent[] = $this->transaction('QS', $date, '0.00', '0.00', 'lunas', ['status_transaksi' => 'selesai', 'tanggal_selesai' => $date]);
        $recent[] = $this->transaction('QP', $date, '25.25', '20.25', 'belum_bayar', [
            'jenis' => 'servis', 'id_pelanggan' => $this->customer, 'nama_pelanggan' => 'Dummy snapshot',
            'id_kendaraan' => $this->vehicle, 'no_polisi' => 'BM 0 ZZ',
            'tipe_diskon' => 'nominal', 'nilai_diskon' => '5.00', 'diskon' => '5.00',
        ]);
        $this->query('UPDATE pelanggan SET nama_pelanggan = ? WHERE id_pelanggan = ?', ['Dummy master baru', $this->customer]);
        $this->query('UPDATE kendaraan SET no_polisi = ? WHERE id_kendaraan = ?', ['BM 5000 ZZ', $this->vehicle]);
        return array_reverse($recent);
    }

    public function prepareInventoryLoad(int $parts = 128): void
    {
        $originalPart = $this->part;
        $originalBatches = $this->batches;
        try {
            for ($i = 0; $i < $parts; $i++) {
                $this->part = $this->part('PERF-' . $i . '-', '70.00', 7, 1);
                $this->batches = [
                    $this->receipt($this->part, '2026-01-02 09:00:00', 4, 0, '50.00', '0.00'),
                    $this->receipt($this->part, '2026-02-02 09:00:00', 4, 3, '60.00', '50.00', 'tunai'),
                    $this->receipt($this->part, '2026-03-02 09:00:00', 4, 4, '70.00', '60.00', 'transfer'),
                ];
                $this->allocate('2026-04-02 10:00:00', null, 3, [[0, 3, '50.00', '150.00']]);
                $this->allocate('2026-05-02 10:00:00', null, 2, [[0, 1, '50.00', '50.00'], [1, 1, '60.00', '60.00']]);
            }
        } finally {
            $this->part = $originalPart;
            $this->batches = $originalBatches;
        }
    }

    public function prepareAuditLoad(int $pending, int $schedules): void
    {
        for ($i = 0; $i < $pending; $i++) {
            $id = $this->transaction('PR' . $i, '2026-11-01 10:00:00', '15.05', '15.05', 'belum_bayar',
                ['id_pelanggan' => $this->customer, 'nama_pelanggan' => 'Dummy laporan']);
            $this->item($id, 1, '15.05', '15.05');
        }
        for ($i = 0; $i < $schedules; $i++) {
            $plate = 'BM ' . (1000 + $i) . ' PF';
            $customer = $this->insert('pelanggan', ['nama_pelanggan' => 'Dummy audit ' . $i, 'no_whatsapp' => '6281234567840']);
            $vehicle = $this->insert('kendaraan', ['id_pelanggan' => $customer, 'no_polisi' => $plate,
                'merek' => 'Dummy', 'model' => 'Dummy']);
            $id = $this->transaction('RM' . $i, '2026-11-01 10:00:00', '120.25', '120.25', 'lunas', [
                'jenis' => 'servis', 'id_pelanggan' => $customer, 'nama_pelanggan' => 'Dummy audit ' . $i,
                'id_kendaraan' => $vehicle, 'no_polisi' => $plate, 'status_transaksi' => 'selesai',
                'tanggal_selesai' => '2026-11-01 11:00:00',
            ]);
            $this->insert('transaksi_detail', ['id_transaksi' => $id, 'id_jasa' => $this->service, 'tipe' => 'jasa',
                'nama_item' => 'Dummy jasa', 'qty' => 1, 'harga' => '120.25', 'subtotal' => '120.25']);
            $this->payment($id, '2026-11-01 10:30:00', '120.25');
            $this->insert('jadwal_servis', ['id_transaksi' => $id, 'interval_bulan' => 1,
                'tanggal_servis_berikutnya' => '2026-12-01', 'status' => 'aktif']);
        }
        for ($i = 0; $i < $pending + 12; $i++) {
            $this->insert('jasa', ['nama_jasa' => 'Dummy katalog audit ' . $i, 'harga' => '120.25']);
        }
    }

    public function addDashboardOperation(int $index, DateTimeImmutable $today): array
    {
        $name = 'Dummy Pelanggan Dengan Nama Panjang Untuk Memeriksa Tampilan Dashboard';
        $part = $this->insert('sparepart', ['kode_sparepart' => 'RD' . $index . $this->tag,
            'nama_sparepart' => 'Dummy Kit Suku Cadang Dengan Nama Panjang Untuk Memeriksa Tampilan Dashboard',
            'harga_beli' => '0.00', 'harga_jual' => '0.00', 'stok' => 1, 'satuan' => 'unit']);
        $customer = $this->insert('pelanggan', ['nama_pelanggan' => $name, 'no_whatsapp' => '628123456790' . $index]);
        $plate = 'D 1234 X' . chr(65 + $index);
        $vehicle = $this->insert('kendaraan', ['id_pelanggan' => $customer, 'no_polisi' => $plate,
            'merek' => 'Dummy Motor', 'model' => 'Model Kendaraan Panjang']);
        $identity = ['jenis' => 'servis', 'id_pelanggan' => $customer, 'nama_pelanggan' => $name,
            'id_kendaraan' => $vehicle, 'no_polisi' => $plate];
        $service = $this->transaction('AD' . $index, '2026-12-12 10:00:00', '9999999999999.99', '9999999999999.99',
            'belum_bayar', $identity);
        $source = $this->transaction('SD' . $index, '2026-11-01 10:00:00', '0.00', '0.00', 'lunas',
            $identity + ['status_transaksi' => 'selesai', 'tanggal_selesai' => '2026-11-01 11:00:00']);
        $target = $today->modify('+2 days')->format('Y-m-d');
        $reminder = $this->insert('jadwal_servis', ['id_transaksi' => $source, 'interval_bulan' => 1,
            'tanggal_servis_berikutnya' => $target, 'status' => 'aktif']);
        return compact('part', 'service', 'reminder');
    }

    private function expense(string $date, string $category, string $amount, string $method): int
    {
        return $this->insert('pengeluaran', ['id_user' => $this->user, 'tanggal' => $date, 'kategori' => $category,
            'nama_pengeluaran' => 'Dummy ' . $this->tag, 'jumlah' => $amount, 'metode' => $method]);
    }

    private function part(string $suffix, string $price, int $units, int $active): int
    {
        return $this->insert('sparepart', ['kode_sparepart' => $suffix . $this->tag, 'nama_sparepart' => 'Dummy laporan',
            'harga_beli' => $price, 'harga_jual' => '99.00', 'stok' => $units, 'satuan' => 'unit', 'is_active' => $active]);
    }

    private function receipt(int $part, string $date, int $initial, int $remaining, string $cost, string $previous,
        ?string $method = null): int
    {
        $id = $this->insert('persediaan', ['id_user' => $this->user, 'id_sparepart' => $part, 'jenis' => 'masuk',
            'tanggal' => $date, 'jumlah' => $initial, 'harga_beli' => $cost, 'metode_pembayaran' => $method,
            'sumber_mutasi' => $method === null ? 'stok_awal' : 'pembelian']);
        $this->insert('riwayat_harga', ['id_sparepart' => $part, 'id_user' => $this->user, 'jenis' => 'beli',
            'harga_lama' => $previous, 'harga_baru' => $cost, 'tanggal' => $date, 'keterangan' => 'Mutasi stok masuk #' . $id]);
        return $this->insert('batch_stok', ['id_persediaan' => $id, 'tanggal_masuk' => $date,
            'jumlah_awal' => $initial, 'jumlah_sisa' => $remaining, 'harga_modal' => $cost]);
    }

    private function transaction(string $suffix, string $date, string $subtotal, string $total, string $status,
        array $fields = []): int
    {
        return $this->insert('transaksi', $fields + ['id_user' => $this->user, 'no_nota' => $suffix . $this->tag,
            'tanggal' => $date, 'jenis' => 'retail', 'subtotal' => $subtotal, 'total' => $total, 'status_pembayaran' => $status]);
    }

    private function cancel(string $suffix, string $date, string $cancelled, string $total, string $agreement, string $status,
        int $qty = 1, string $price = '70.00', string $hpp = '0.00'): array
    {
        $id = $this->transaction($suffix, $date, $total, $total, $status, [
            'status_transaksi' => 'batal', 'tanggal_batal' => $cancelled, 'alasan_batal' => 'Dummy',
            'refund_disepakati' => $agreement,
        ]);
        return ['id' => $id, 'detail' => $this->item($id, $qty, $price, $total, $hpp)];
    }

    private function item(int $id, int $qty, string $price, string $subtotal, string $hpp = '0.00'): int
    {
        return $this->insert('transaksi_detail', ['id_transaksi' => $id, 'id_sparepart' => $this->part,
            'tipe' => 'sparepart', 'nama_item' => 'Dummy suku cadang', 'qty' => $qty, 'harga' => $price,
            'subtotal' => $subtotal, 'total_hpp' => $hpp]);
    }

    private function payment(int $id, string $date, string $amount, string $method = 'tunai', string $change = '0.00',
        ?string $tender = null, string $kind = 'pembayaran'): void
    {
        $this->insert('pembayaran', ['id_transaksi' => $id, 'id_user' => $this->user, 'jenis' => $kind, 'tanggal' => $date,
            'jumlah' => $amount, 'metode' => $method, 'kembalian' => $change,
            'uang_diterima' => $kind === 'pembayaran' && $method === 'tunai' ? ($tender ?? $amount) : null]);
    }

    private function allocate(string $date, ?int $item, int $qty, array $allocations, ?int $origin = null): array
    {
        $movement = $this->insert('persediaan', ['id_sparepart' => $this->part, 'id_user' => $this->user, 'id_detail' => $item,
            'jenis' => $origin === null ? 'keluar' : 'pengembalian', 'tanggal' => $date, 'jumlah' => $qty,
            'sumber_mutasi' => $origin === null ? ($item === null ? 'pengeluaran_manual' : 'transaksi') : 'pengembalian']);
        $ids = [];
        foreach ($allocations as [$batch, $units, $cost, $subtotal]) {
            $ids[] = $this->insert('alokasi_stok', ['id_persediaan' => $movement, 'id_batch' => $this->batches[$batch],
                'id_alokasi_asal' => $origin, 'jumlah' => $units, 'harga_modal' => $cost, 'subtotal_hpp' => $subtotal]);
        }
        return $ids;
    }

    private function insert(string $table, array $fields): int
    {
        $this->query("INSERT INTO $table (" . implode(', ', array_keys($fields)) . ') VALUES ('
            . implode(', ', array_fill(0, count($fields), '?')) . ')', array_values($fields));
        $id = (int) $this->pdo->lastInsertId();
        $this->ids[$table][] = $id;
        return $id;
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }
}

final class ReportProbe extends PDOStatement
{
    private array $bindings = [];

    protected function __construct(private readonly Closure $afterRead)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->bindings[$param] = [$value, $type];
        return parent::bindValue($param, $value, $type);
    }

    public function execute(?array $params = null): bool
    {
        $start = hrtime(true);
        $result = parent::execute($params);
        $elapsed = (hrtime(true) - $start) / 1e6;
        $bindings = $this->bindings;
        if ($params !== null) {
            $bindings = [];
            foreach ($params as $index => $value) {
                $bindings[$index + 1] = [$value, PDO::PARAM_STR];
            }
        }
        ($this->afterRead)($this->queryString, $bindings, $elapsed);
        return $result;
    }
}

function equalReport(mixed $actual, mixed $expected, string $message): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true)
            . "\nActual: " . var_export($actual, true));
    }
}

function checksumReport(PDO $pdo): array
{
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    return $pdo->query('CHECKSUM TABLE ' . implode(', ', $tables))->fetchAll();
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';
$tag = $argv[1] ?? '';
if ($config['environment'] !== 'test' || !preg_match('/\A[a-f0-9]{24}\z/', $tag)) {
    throw new RuntimeException('Fixture laporan memerlukan APP_ENV=test dan tag acak.');
}

$settings = Database::settings('test');
$pdo = Database::connect($settings);
equalReport($pdo->query('SELECT DATABASE()')->fetchColumn(), 'total_motor_service_2_test', 'Isolasi fixture');
$stmt = $pdo->prepare('SELECT id_user FROM users WHERE username = ? AND is_active = 1');
$stmt->execute(["auth-$tag-active"]);
$user = $stmt->fetchColumn() ?: throw new RuntimeException('Administrator dummy tidak ditemukan.');
$baseline = checksumReport($pdo);
$browser = in_array('--browser', $argv, true);
$fixture = new FinancialReportFixture($pdo, (int) $user, $tag, $browser);
$service = new FinancialReportService($pdo);
$read = static fn (string $start, string $end, array $opts = []): array =>
    $service->read($opts + ['awal' => $start, 'akhir' => $end]);
$feb = static fn (array $opts = []): array => $read('2024-02-01', '2024-02-29', $opts);

try {
    $pdo->beginTransaction();
    $ids = $fixture->prepare();
    $pdo->commit();
    $before = checksumReport($pdo);
    if ($browser) {
        echo "READY\n";
        fflush(STDOUT);
        fgets(STDIN);
        equalReport(checksumReport($pdo), $before, 'UI laporan hanya membaca seluruh tabel');
        echo "[PASS] Checksum tabel tetap sama selama uji UI dan HTTP\n";
        return;
    }
    $report = $feb()['ringkasan'];
    $revenue = $report['pendapatan'];
    equalReport([$revenue['total'], $revenue['jumlah_transaksi'], $revenue['per_jenis']['servis']['total'],
        $revenue['per_jenis']['retail']['total'], $revenue['subtotal_jasa'], $revenue['subtotal_sparepart'], $revenue['diskon']],
        ['331.45', 4, '170.55', '160.90', '120.25', '241.20', '30.00'], 'Omzet dan rincian jenis/item');
    $sold = array_column($feb(['detail' => 'pendapatan'])['detail']['rekaman'], null, 'id_transaksi');
    equalReport([$sold[$ids['zero']]['total'], $sold[$ids['anonymous']]['hpp'], $sold[$ids['service']]['hpp']],
        ['0.00', '92.15', '30.75'], 'Ritel nol, FIFO multibatch dan servis campuran');
    equalReport($report['laba_rugi'], ['pendapatan_normal' => '331.45', 'hpp_selesai' => '163.70', 'laba_kotor' => '167.75',
        'beban_operasional' => '39.40', 'kerugian_stok_manual' => '50.50', 'pembayaran_sebelum_batal' => '96.00',
        'refund_disepakati' => '55.60', 'dana_pembatalan_ditahan' => '40.40', 'hpp_pembatalan' => '40.80',
        'laba_bersih' => '77.45'], 'Laba rugi D08');
    $cancelled = array_column($feb(['detail' => 'pembatalan'])['detail']['rekaman'], null, 'id_transaksi');
    equalReport([$cancelled[$ids['partial']['id']]['dana_ditahan'], $cancelled[$ids['partial']['id']]['hpp'], count($cancelled)],
        ['40.40', '40.80', 3], 'Retur sebagian, batal tanpa bayar, dan batal lintas periode');
    echo "[PASS] Pendapatan, FIFO, diskon, laba D08, retur sebagian dan pembatalan\n";

    $cash = $report['arus_kas'];
    equalReport([$cash['kas_masuk'], $cash['kas_keluar'], $cash['pembelian'], $cash['pengeluaran'], $cash['refund'],
        $cash['arus_kas_bersih'], $cash['per_metode']['tunai']['arus_kas_bersih'], $cash['per_metode']['transfer']['arus_kas_bersih']],
        ['238.70', '200.00', '150.50', '39.40', '10.10', '38.70', '175.15', '-136.45'], 'Arus kas aktual per sumber dan metode');
    equalReport($feb(['detail' => 'arus_kas'])['detail']['jumlah_rekaman'], 10, 'Satu baris per peristiwa arus kas');
    $jan = $read('2024-01-01', '2024-01-31')['ringkasan'];
    equalReport([$jan['pendapatan']['total'], $jan['arus_kas']['kas_masuk'], $jan['arus_kas']['pembelian'],
        $jan['arus_kas']['arus_kas_bersih'], $jan['laba_rugi']['laba_bersih']],
        ['0.00', '50.25', '122.40', '-80.95', '-8.80'], 'DP mendahului pengakuan, kembalian dan arus kas negatif');
    $march = $read('2024-03-01', '2024-03-03')['ringkasan'];
    equalReport([$march['pendapatan']['total'], $march['arus_kas']['kas_masuk'], $march['arus_kas']['refund'],
        $march['laba_rugi']['laba_bersih']], ['0.00', '120.30', '32.50', '0.00'], 'Pelunasan lama dan dua realisasi refund');
    echo "[PASS] Arus kas Tunai/Transfer, DP, pelunasan, pembelian, refund lintas periode dan nilai negatif\n";

    equalReport($report['piutang'], ['piutang' => ['jumlah_transaksi' => 2, 'saldo' => '160.80'],
        'proses' => ['jumlah_transaksi' => 2, 'pembayaran' => '22.30', 'tagihan' => null, 'sisa_tagihan' => null,
            'status_tagihan' => 'tidak_tersedia'],
        'refund' => ['jumlah_pembatalan' => 3, 'refund_disepakati' => '55.60', 'refund_aktual' => '10.10', 'kewajiban' => '45.50'],
        'jumlah_anomali_ledger' => 0], 'Posisi Februari dan ketersediaan tagihan historis Proses');
    equalReport([$jan['piutang']['piutang']['saldo'], $jan['piutang']['proses']['pembayaran'], $jan['piutang']['refund']['kewajiban']],
        ['0.00', '50.25', '0.00'], 'Tidak memakai tagihan, status, atau kesepakatan masa depan');
    equalReport([$march['piutang']['piutang']['saldo'], $march['piutang']['refund']['kewajiban']],
        ['40.50', '25.25'], 'Saldo kredit dan refund setelah realisasi');
    equalReport(array_column($feb(['detail' => 'piutang'])['detail']['rekaman'], 'sisa_tagihan', 'id_transaksi'),
        [$ids['service'] => '120.30', $ids['credit'] => '40.50'], 'Detail piutang mengeluarkan retail lunas dan nol');
    $open = $feb(['jenis' => 'transaksi', 'jenis_transaksi' => 'retail', 'status_transaksi' => 'proses'])['detail']['rekaman'];
    equalReport([count($open), $open[1]['id_transaksi'], $open[0]['tanggal_batal'], $open[0]['total']],
        [2, $ids['working'], null, null], 'Filter status pada cutoff dan detail Proses historis');
    $today = date('Y-m-d');
    $live = $read($today, $today, ['jenis' => 'piutang'])['ringkasan']['piutang']['proses'];
    equalReport([$live['tagihan'], $live['sisa_tagihan'], $live['status_tagihan']],
        ['40.50', '30.45', 'snapshot_hari_ini'], 'Tagihan Proses hari berjalan');
    echo "[PASS] Piutang historis, transaksi Proses, filter nota, refund terutang dan cutoff masa depan\n";

    foreach ([
        '2023-12-31' => ['10', '102.50'], '2024-01-31' => ['15', '205.15'],
        '2024-02-06' => ['7', '161.50'], '2024-02-07' => ['8', '181.90'], '2024-02-29' => ['6', '131.40'],
    ] as $date => $expected) {
        $stock = $read($date, $date, ['jenis' => 'persediaan'])['ringkasan']['persediaan']['stok'];
        equalReport([$stock['jumlah_unit'], $stock['nilai']], $expected, 'Rekonstruksi batch ' . $date);
    }
    $stockRows = array_column($feb(['detail' => 'stok'])['detail']['rekaman'], null, 'id_sparepart');
    equalReport([$stockRows[$ids['inactive']]['status_master_terkini'], $stockRows[$ids['inactive']]['nilai']],
        [0, '11.00'], 'SKU nonaktif dengan stok');
    equalReport(array_column($feb(['detail' => 'batch'])['detail']['rekaman'], 'nilai'), ['11.00', '120.40'], 'Detail modal batch');
    equalReport(array_column($report['persediaan']['mutasi'], 'nilai', 'sumber_mutasi'),
        ['pembelian' => '150.50', 'transaksi' => '194.15', 'pengeluaran_manual' => '50.50', 'pengembalian' => '20.40'],
        'Mutasi periode tersedia per sumber');
    equalReport($report['persediaan']['mutasi_per_jenis']['keluar'],
        ['jumlah_mutasi' => 5, 'jumlah_unit' => '15', 'nilai' => '244.65'], 'Ringkasan seluruh mutasi keluar');
    equalReport($feb(['detail' => 'mutasi'])['detail']['jumlah_rekaman'], 7, 'Alokasi multibatch tidak menggandakan mutasi');
    echo "[PASS] Persediaan historis, batas tahun, modal asal, mutasi dan SKU nonaktif\n";

    $expenses = $report['pengeluaran'];
    equalReport([$expenses['nominal'], $expenses['jumlah_entri'], array_column($expenses['kategori'], 'nominal', 'kategori'),
        array_column($expenses['metode'], 'nominal', 'metode')],
        ['39.40', 3, ['Air' => '3.30', 'Listrik' => '36.10'], ['transfer' => '11.15', 'tunai' => '28.25']],
        'Pengeluaran aktual pecahan, kategori dan metode');
    $leap = $read('2024-02-29', '2024-02-29')['ringkasan'];
    equalReport([$leap['pendapatan']['total'], $leap['arus_kas']['kas_masuk'], $leap['pengeluaran']['nominal']],
        ['170.55', '0.00', '24.95'], 'Hari kabisat berakhir tepat sebelum pelunasan');
    $empty = $read('2023-12-30', '2023-12-30', ['detail' => 'arus_kas', 'page' => 999]);
    equalReport([$empty['ringkasan']['pendapatan']['total'], $empty['ringkasan']['persediaan']['stok']['nilai'],
        $empty['ringkasan']['piutang']['proses']['sisa_tagihan'], $empty['ringkasan']['arus_kas']['kas_masuk'],
        $empty['detail']['page'], $empty['detail']['rekaman']], ['0.00', '0.00', '0.00', '0.00', 1, []], 'Periode kosong');

    $start = hrtime(true);
    $wide = $read('2091-01-01', '2091-01-01', ['detail' => 'pengeluaran', 'page' => 999]);
    $wideSales = $read('2028-01-01', '2028-01-01', ['detail' => 'pendapatan', 'page' => 2]);
    $milliseconds = (int) ((hrtime(true) - $start) / 1000000);
    $expectedWide = '10239999999999989.77';
    equalReport([$wide['ringkasan']['pengeluaran']['nominal'], $wide['ringkasan']['arus_kas']['arus_kas_bersih'],
        $wide['ringkasan']['laba_rugi']['laba_bersih'], $wide['detail']['jumlah_rekaman'], $wide['detail']['page']],
        [$expectedWide, '-' . $expectedWide, '-' . $expectedWide, 1025, 52], 'Agregat nominal dan paginasi di atas batas JS');
    equalReport([$wideSales['ringkasan']['pendapatan']['total'], $wideSales['ringkasan']['arus_kas']['kas_masuk'],
        $wideSales['detail']['jumlah_rekaman'], count($wideSales['detail']['rekaman'])],
        ['639999999999999.36', '639999999999999.36', 64, 20], 'Agregat omzet lebih besar dari DECIMAL per rekaman');
    equalReport(Rupiah::sumDecimals('-123456789012345678901.01', '123456789012345678902.00', '-1.00'),
        '-0.01', 'Carry dan selisih bertanda untuk agregat lebar');
    echo "[PASS] Presisi, tahun kabisat, interval kosong dan paginasi. Dua laporan beban uji: {$milliseconds} ms\n";

    $source = $pdo->query(<<<'SQL'
        SELECT
          (SELECT SUM(total) FROM transaksi WHERE status_transaksi = 'selesai' AND MONTH(tanggal_selesai) = 2
            AND YEAR(tanggal_selesai) = 2024) AS omzet,
          (SELECT SUM(d.total_hpp) FROM transaksi_detail d JOIN transaksi t USING (id_transaksi)
            WHERE status_transaksi = 'selesai' AND MONTH(tanggal_selesai) = 2 AND YEAR(tanggal_selesai) = 2024) AS hpp,
          (SELECT SUM(jumlah) FROM pembayaran WHERE jenis = 'pembayaran' AND MONTH(tanggal) = 2 AND YEAR(tanggal) = 2024) AS kas,
          (SELECT SUM(jumlah) FROM pembayaran WHERE jenis = 'refund' AND MONTH(tanggal) = 2 AND YEAR(tanggal) = 2024) AS refund,
          (SELECT SUM(jumlah) FROM pengeluaran WHERE MONTH(tanggal) = 2 AND YEAR(tanggal) = 2024) AS biaya,
          (SELECT SUM(b.jumlah_awal * b.harga_modal) FROM batch_stok b JOIN persediaan p USING (id_persediaan)
            WHERE p.sumber_mutasi = 'pembelian' AND MONTH(p.tanggal) = 2 AND YEAR(p.tanggal) = 2024) AS pembelian,
          (SELECT SUM(jumlah_sisa * harga_modal) FROM batch_stok) AS persediaan
        SQL)->fetch();
    equalReport(array_values($source), [$revenue['total'], $report['laba_rugi']['hpp_selesai'], $cash['kas_masuk'],
        $cash['refund'], $expenses['nominal'], $cash['pembelian'], $report['persediaan']['stok']['nilai']],
        'Rekonsiliasi independen ke header, HPP detail, ledger, pengeluaran dan saldo batch akhir');
    $checks = (new TransactionAuditRepository($pdo))->discrepancies()
        + (new InventoryRepository($pdo))->allocationDiscrepancies() + (new InventoryAuditRepository($pdo))->discrepancies();
    equalReport(array_filter($checks), [], 'Audit sumber transaksi dan persediaan');
    equalReport(checksumReport($pdo), $before, 'Checksum seluruh tabel sama setelah semua laporan');
    echo "[PASS] Rekonsiliasi sumber, audit FIFO/transaksi dan checksum baca-saja\n";

    $writer = Database::connect($settings);
    $pdo->beginTransaction();
    $fixture->prepareInventoryLoad();
    $pdo->commit();
    $performanceBaseline = checksumReport($pdo);
    $volume = $pdo->query('SELECT (SELECT COUNT(*) FROM transaksi) AS transaksi, (SELECT COUNT(*) FROM pembayaran) AS pembayaran,
        (SELECT COUNT(*) FROM pengeluaran) AS pengeluaran, (SELECT COUNT(*) FROM persediaan) AS mutasi,
        (SELECT COUNT(*) FROM batch_stok) AS batch, (SELECT COUNT(*) FROM alokasi_stok) AS alokasi')->fetch();
    $captured = [];
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReportProbe::class, [static function (string $sql, array $bindings) use (&$captured): void {
        $captured[] = [$sql, $bindings];
    }]]);
    $performance = [];
    $scenarios = [
        'ringkas_sebulan' => ['2024-02-01', '2024-02-29', []],
        'ringkas_68_tahun' => ['2023-01-01', '2091-01-01', []],
        'halaman_52_biaya' => ['2023-01-01', '2091-01-01', ['detail' => 'pengeluaran', 'page' => 52]],
        'batch_historis' => ['2023-01-01', '2026-04-30', ['jenis' => 'persediaan', 'detail' => 'batch', 'page' => 2]],
    ];
    foreach ($scenarios as $label => $args) {
        $captured = [];
        $start = hrtime(true);
        $payload = $read(...$args);
        $elapsed = round((hrtime(true) - $start) / 1000000, 1);
        $plan = [];
        foreach ($captured as [$sql, $bindings]) {
            $explain = $writer->prepare('EXPLAIN ' . $sql);
            foreach ($bindings as $parameter => [$value, $type]) {
                $explain->bindValue($parameter, $value, $type);
            }
            $explain->execute();
            foreach ($explain->fetchAll() as $row) {
                if ($row['table'] !== null) {
                    $plan[] = $row['table'] . ':' . $row['type'] . ':' . ($row['key'] ?? '—');
                }
            }
        }
        $performance[$label] = ['ms' => $elapsed, 'queries' => count($captured),
            'rows' => count($payload['detail']['rekaman'] ?? []), 'plan' => array_values(array_unique($plan))];
    }
    equalReport($performance['ringkas_68_tahun']['queries'], $performance['ringkas_sebulan']['queries'], 'Laporan tidak menambah query per rekaman');
    equalReport($performance['halaman_52_biaya']['queries'], $performance['ringkas_68_tahun']['queries'] + 2, 'Detail memakai count dan halaman');
    equalReport($performance['batch_historis']['rows'], 20, 'Halaman kedua batch historis');
    equalReport(checksumReport($pdo), $performanceBaseline, 'Checksum seluruh tabel sama setelah uji performa');
    echo '[PERF] ' . json_encode(['volume' => $volume, 'measurements' => $performance], JSON_THROW_ON_ERROR) . PHP_EOL;

    $changed = false;
    $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ReportProbe::class, [static function () use ($pdo, $writer, $ids, $user, &$changed): void {
        if ($changed) {
            return;
        }
        $changed = true;
        try {
            $pdo->exec('UPDATE pengeluaran SET jumlah = jumlah WHERE 1 = 0');
            throw new RuntimeException('Koneksi laporan menerima UPDATE.');
        } catch (PDOException $error) {
            equalReport((int) $error->errorInfo[1], 1792, 'MySQL menolak UPDATE dalam transaksi read only');
        }
        $editor = new ExpenseService($writer, new ExpenseRepository($writer));
        $old = $editor->detail($ids['edit']);
        $fields = ['tanggal' => '2024-03-01', 'jumlah' => '13.00', 'keterangan' => '']
            + array_intersect_key($old, array_flip(['kategori', 'nama_pengeluaran', 'metode', 'version']));
        $editor->save($ids['edit'], (int) $user, $editor->validate($fields, true));
    }]]);
    $snapshot = $feb(['detail' => 'pengeluaran']);
    equalReport([$changed, $snapshot['ringkasan']['pengeluaran']['nominal'], $snapshot['detail']['jumlah_rekaman'],
        $snapshot['ringkasan']['laba_rugi']['laba_bersih'], $snapshot['ringkasan']['arus_kas']['arus_kas_bersih']],
        [true, '39.40', 3, '77.45', '38.70'], 'Commit di tengah pembacaan tidak mengubah snapshot');
    $updated = $feb()['ringkasan'];
    equalReport([$updated['pengeluaran']['nominal'], $updated['laba_rugi']['laba_bersih'], $updated['arus_kas']['arus_kas_bersih'],
        $read('2024-03-01', '2024-03-01')['ringkasan']['pengeluaran']['nominal']],
        ['28.25', '88.60', '49.85', '13.00'], 'Snapshot berikutnya menunjukkan edit nominal dan pemindahan periode');
    echo "[PASS] MySQL read-only dan REPEATABLE READ saat edit pengeluaran commit dari koneksi lain\n";
    echo json_encode(['nominal' => $wide['ringkasan']['pengeluaran']['nominal']], JSON_THROW_ON_ERROR) . PHP_EOL;
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->beginTransaction();
    try {
        $fixture->cleanup();
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    equalReport(checksumReport($pdo), $baseline, 'Cleanup fixture memulihkan seluruh checksum');
}
