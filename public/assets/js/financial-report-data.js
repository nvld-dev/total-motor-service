import { rupiah } from './transaction-money.js';

const number = new Intl.NumberFormat('id-ID');
const labels = {
    servis: 'Servis', retail: 'Retail', selesai: 'Selesai', proses: 'Proses', batal: 'Batal',
    tunai: 'Tunai', transfer: 'Transfer', masuk: 'Masuk', keluar: 'Keluar', pengembalian: 'Pengembalian',
    stok_awal: 'Stok awal', pembelian: 'Pembelian stok', transaksi: 'Transaksi', pengeluaran_manual: 'Pengeluaran manual',
    pembayaran: 'Pembayaran pelanggan', pengeluaran: 'Pengeluaran operasional', refund: 'Refund aktual',
};

export function formatReportValue(value, type) {
    if (value === null || value === undefined) return '—';
    if (type === 'money') return value.startsWith('-') ? '−' + rupiah(value.slice(1)) : rupiah(value);
    if (type === 'count') return number.format(BigInt(value));
    if (type === 'date') return value.slice(0, 10).split('-').reverse().join('/') + (value.length > 10 ? ' ' + value.slice(11, 16) : '');
    if (type === 'label') return labels[value] ?? value;
    return value;
}

const namedValues = (record, fields) => fields.map(([key, label, type = 'money']) => [label, record[key], type]);
const money = (label, value, icon, tone, definition) => [label, value, 'money', icon, tone, definition];
const count = (label, value, icon, tone, definition) => [label, value, 'count', icon, tone, definition];
const expenses = [['kategori', 'Kategori'], ['metode', 'Metode']];
const cashSources = [
    ['pembayaran', 'Pembayaran pelanggan'], ['pembelian', 'Pembelian stok yang dibayar'],
    ['pengeluaran', 'Pengeluaran operasional'], ['refund', 'Refund aktual'],
];

export function reportPresentation({ jenis, ringkasan, definisi }) {
    const s = ringkasan[jenis];
    const d = definisi[jenis];
    switch (jenis) {
    case 'ringkasan': {
        const { pendapatan, laba_rugi: laba, arus_kas: kas, piutang, persediaan, pengeluaran } = ringkasan;
        const kpis = [
            money('Pendapatan Neto', pendapatan.total, 'circle-dollar-sign', 'brand', definisi.pendapatan.total),
            money('Laba Bersih Sederhana', laba.laba_bersih, 'chart-no-axes-column-increasing', 'success', definisi.laba_rugi.laba_bersih),
            money('Arus Kas Bersih', kas.arus_kas_bersih, 'arrow-left-right', 'neutral', definisi.arus_kas.arus_kas_bersih),
        ];
        return { kpis, summaries: [
            ['Aktivitas selama periode', [['Pengeluaran operasional', pengeluaran.nominal, 'money'],
                ['Kas masuk', kas.kas_masuk, 'money'], ['Kas keluar', kas.kas_keluar, 'money']]],
            ['Posisi pada tanggal akhir', [['Piutang transaksi selesai', piutang.piutang.saldo, 'money'],
                ['Kewajiban refund', piutang.refund.kewajiban, 'money'], ['Nilai persediaan FIFO', persediaan.stok.nilai, 'money']]],
        ] };
    }
    case 'pendapatan':
        return { kpis: [
            money('Pendapatan Neto', s.total, 'circle-dollar-sign', 'brand', d.total),
            money('Pendapatan Servis', s.per_jenis.servis.total, 'receipt-text', 'success', 'Pendapatan neto dari transaksi Servis yang selesai dalam periode.'),
            money('Pendapatan Retail', s.per_jenis.retail.total, 'package', 'neutral', 'Pendapatan neto dari transaksi Retail yang selesai dalam periode.'),
        ], summaries: [['Komponen pendapatan', namedValues(s, [
            ['subtotal_jasa', 'Subtotal jasa sebelum diskon'], ['subtotal_sparepart', 'Subtotal suku cadang sebelum diskon'],
            ['diskon', 'Diskon transaksi'], ['total', 'Pendapatan neto'], ['jumlah_transaksi', 'Transaksi selesai', 'count'],
        ]), 'Omzet mengikuti tanggal selesai. Diskon disajikan terpisah dari subtotal jasa dan suku cadang.']] };
    case 'laba_rugi':
        return { kpis: [
            money('Pendapatan Normal', s.pendapatan_normal, 'circle-dollar-sign', 'brand', 'Pendapatan neto transaksi selesai.'),
            money('Laba Kotor', s.laba_kotor, 'chart-no-axes-column-increasing', 'neutral', d.laba_kotor),
            money('Laba Bersih Sederhana', s.laba_bersih, 'wallet', 'success', d.laba_bersih),
        ], summaries: [['Perhitungan laba rugi sederhana', namedValues(s, [
            ['pendapatan_normal', 'Pendapatan normal'], ['hpp_selesai', 'Kurangi HPP FIFO transaksi selesai'],
            ['laba_kotor', 'Laba kotor'], ['beban_operasional', 'Kurangi pengeluaran operasional'],
            ['kerugian_stok_manual', 'Kurangi kerugian stok manual'], ['dana_pembatalan_ditahan', 'Tambah dana pembatalan yang ditahan'],
            ['hpp_pembatalan', 'Kurangi HPP barang batal yang tidak kembali'], ['laba_bersih', 'Laba bersih sederhana'],
        ]), 'Ringkasan untuk pemantauan operasional bengkel.']] };
    case 'arus_kas':
        return { kpis: [
            money('Kas Masuk', s.kas_masuk, 'arrow-down-left', 'success', d.kas_masuk),
            money('Kas Keluar', s.kas_keluar, 'arrow-up-right', 'warning', d.kas_keluar),
            money('Arus Kas Bersih', s.arus_kas_bersih, 'arrow-left-right', 'brand', d.arus_kas_bersih),
        ], summaries: [
            ['Sumber arus kas', namedValues(s, cashSources), 'Arus kas bersih adalah selisih penerimaan dan pengeluaran periode. Saldo kas fisik bengkel tidak disajikan.'],
            ...Object.entries(s.per_metode).map(([method, values]) => [labels[method], namedValues(values, [
                ['kas_masuk', 'Kas masuk'], ['kas_keluar', 'Kas keluar'], ['arus_kas_bersih', 'Arus kas bersih'], ...cashSources.slice(1),
            ])]),
        ] };
    case 'piutang': {
        const { piutang, proses, refund } = s;
        return { kpis: [
            money('Piutang Selesai', piutang.saldo, 'wallet', 'brand', d.piutang),
            count('Transaksi Proses', proses.jumlah_transaksi, 'clock', 'neutral', d.proses),
            money('Kewajiban Refund', refund.kewajiban, 'rotate-ccw', 'warning', d.refund),
        ], summaries: [
            ['Piutang transaksi selesai', namedValues(piutang, [['jumlah_transaksi', 'Jumlah transaksi bersaldo', 'count'], ['saldo', 'Saldo piutang']])],
            ['Transaksi Proses', namedValues(proses, [['tagihan', 'Tagihan'], ['pembayaran', 'Pembayaran aktual'], ['sisa_tagihan', 'Sisa tagihan']])],
            ['Kewajiban refund', namedValues(refund, [['refund_disepakati', 'Refund disepakati'], ['refund_aktual', 'Refund aktual'], ['kewajiban', 'Sisa kewajiban']])],
        ], notice: s.jumlah_anomali_ledger ? `${number.format(s.jumlah_anomali_ledger)} transaksi memiliki indikasi anomali ledger.` : '' };
    }
    case 'persediaan':
        return { kpis: [
            count('Unit Persediaan', s.stok.jumlah_unit, 'boxes', 'neutral', d.stok),
            money('Nilai Persediaan FIFO', s.stok.nilai, 'package', 'brand', d.stok),
            money('Kerugian Stok Manual', s.kerugian_stok_manual, 'arrow-up-right', 'warning', d.kerugian_stok_manual),
        ], summaries: [
            ['Posisi pada tanggal akhir', namedValues(s.stok, [['jumlah_sku', 'Suku cadang dengan saldo', 'count'],
                ['jumlah_unit', 'Jumlah unit', 'count'], ['nilai', 'Nilai modal FIFO']])],
            ['Mutasi selama periode', Object.entries(s.mutasi_per_jenis).map(([kind, row]) => [labels[kind],
                `${formatReportValue(row.jumlah_unit, 'count')} unit · ${formatReportValue(row.nilai, 'money')}`])
                .concat([['Kerugian stok manual', s.kerugian_stok_manual, 'money']])],
        ] };
    case 'pengeluaran':
        return { kpis: [
            money('Total Pengeluaran', s.nominal, 'wallet', 'brand', d.nominal),
            count('Jumlah Pengeluaran', s.jumlah_entri, 'receipt-text', 'neutral', 'Jumlah catatan biaya operasional dalam periode.'),
        ], summaries: expenses.map(([key, label]) => [`Menurut ${label.toLowerCase()}`,
            s[key].map((row) => [key === 'metode' ? labels[row[key]] : row[key], row.nominal, 'money'])]) };
    case 'transaksi':
        return { kpis: [], summaries: [] };
    }
}

const note = ['no_nota', 'Nomor Nota'];
const kind = ['jenis', 'Jenis', 'label'];
const status = ['status_transaksi', 'Status pada Tanggal Akhir', 'label'];
const customer = ['nama_pelanggan', 'Pelanggan'];
const date = ['tanggal', 'Tanggal (WIB)', 'date'];
const bill = ['total', 'Tagihan', 'money'];
const paid = ['pembayaran', 'Pembayaran Aktual', 'money'];
const remaining = ['sisa_tagihan', 'Sisa Tagihan', 'money'];
const units = ['jumlah_unit', 'Unit', 'count'];
const value = ['nilai', 'Nilai Modal', 'money'];
const part = ['kode_sparepart', 'Kode Suku Cadang'];
const partName = ['nama_sparepart', 'Nama Suku Cadang'];
const method = ['metode', 'Metode', 'label'];
const amount = ['nominal', 'Nominal', 'money'];

export const detailColumns = {
    transaksi: [note, date, kind, customer, status, bill, paid],
    pendapatan: [note, ['tanggal_pengakuan', 'Tanggal Selesai (WIB)', 'date'], kind, ['subtotal_jasa', 'Jasa', 'money'],
        ['subtotal_sparepart', 'Suku Cadang', 'money'], ['diskon', 'Diskon', 'money'], ['total', 'Pendapatan Neto', 'money'], ['hpp', 'HPP FIFO', 'money']],
    pembatalan: [note, ['tanggal_pengakuan', 'Tanggal Batal (WIB)', 'date'], kind,
        ['dana_ditahan', 'Dana Ditahan', 'money'], ['hpp', 'HPP Barang Tidak Kembali', 'money']],
    arus_kas: [date, ['sumber', 'Sumber', 'label'], ['referensi', 'Referensi'], ['arah', 'Arah', 'label'], method, amount],
    piutang: [note, customer, ['tanggal_selesai', 'Tanggal Selesai (WIB)', 'date'], bill, paid, remaining, ['anomali_ledger', 'Ledger']],
    proses: [note, customer, date, bill, paid, remaining],
    refund: [note, customer, ['tanggal_batal', 'Tanggal Batal (WIB)', 'date'],
        ['refund_disepakati', 'Refund Disepakati', 'money'], ['refund_aktual', 'Refund Aktual', 'money'], ['sisa_refund', 'Sisa Kewajiban', 'money']],
    pengeluaran: [['nama_pengeluaran', 'Nama Pengeluaran'], date, ['kategori', 'Kategori'], method, amount],
    stok: [part, partName, ['satuan', 'Satuan'], units, value],
    batch: [part, partName, ['id_batch', 'Batch'], ['tanggal_masuk', 'Tanggal Masuk (WIB)', 'date'], ['harga_modal', 'Modal per Unit', 'money'], units, value],
    mutasi: [['id_persediaan', 'ID Mutasi'], date, ['id_sparepart', 'ID Suku Cadang'], kind, ['sumber_mutasi', 'Sumber', 'label'], units, value],
};

export const reportDetails = {
    ringkasan: [],
    transaksi: [['transaksi', 'Daftar Nota']],
    pendapatan: [['pendapatan', 'Transaksi Selesai']],
    laba_rugi: [['pendapatan', 'Transaksi Selesai'], ['pembatalan', 'Transaksi Batal']],
    arus_kas: [['arus_kas', 'Catatan Arus Kas']],
    piutang: [['piutang', 'Piutang Selesai'], ['proses', 'Transaksi Proses'], ['refund', 'Kewajiban Refund']],
    persediaan: [['stok', 'Stok per Suku Cadang'], ['batch', 'Saldo per Batch'], ['mutasi', 'Mutasi Periode']],
    pengeluaran: [['pengeluaran', 'Daftar Pengeluaran']],
};
