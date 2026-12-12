<?php
declare(strict_types=1);

use App\Repositories\InventoryRepository;
use App\Services\FifoService;
use App\Services\PersistentIdempotencyService;
use App\Services\TransactionService;
use App\Services\TransactionOptionsService;

if (PHP_SAPI !== 'cli' || !isset($fixture, $db)) {
    http_response_code(404);
    exit;
}

$fixtureData = $fixture->setup();
$engine = new TransactionService($db);
$user = $fixture->user;
$oil = $fixtureData['oil'];
$part = ['tipe' => 'sparepart', 'id_sparepart' => $oil, 'qty' => 2, 'harga_dilihat' => '80000'];
$labor = ['tipe' => 'jasa', 'id_jasa' => $fixtureData['labor'], 'qty' => 1, 'harga_dilihat' => '50000'];
$service = ['jenis' => 'servis', 'id_pelanggan' => $fixtureData['customer'], 'id_kendaraan' => $fixtureData['vehicle'], 'items' => [$part, $labor]];
$retail = ['jenis' => 'retail', 'id_pelanggan' => $fixtureData['customer'], 'items' => [$part]];
$key = fn (string $operation): string => $engine->issueKey($operation, $user);
$create = fn (array $input): array => $engine->create($user, $key(TransactionService::CREATE), $input);
$header = fn (array $receipt): array => $engine->detail($receipt['id_transaksi'])['transaksi'];
$fresh = fn (int $id): array => ['id_transaksi' => $id, 'versi' => $engine->detail($id)['versi']];

$before = $fixture->stock($oil);
$firstKey = $key(TransactionService::CREATE);
$nominal = $service + ['tipe_diskon' => 'nominal', 'nilai_diskon' => '10000', 'subtotal' => '1.00', 'total' => '1.00'];
$first = $engine->create($user, $firstKey, $nominal);
$record = $header($first);
expectTransaction([$record['subtotal'], $record['diskon'], $record['total'], $record['status_transaksi'], $record['status_pembayaran']]
    === ['210000.00', '10000.00', '200000.00', 'proses', 'belum_bayar'] && $fixture->stock($oil) === $before,
    'Servis kombinasi Rp210.000, diskon nominal Rp10.000 dan total Rp200.000 tanpa perubahan stok');
$replay = $engine->create($user, $firstKey, array_replace($nominal, ['nilai_diskon' => '10000.00', 'total' => '999.99']));
expectTransaction($replay['diulang'] && $replay['id_transaksi'] === $first['id_transaksi'] && $replay['hasil'] == $first['hasil']
    && transactionRejects(409, fn () => $engine->create($user, $firstKey, array_replace($nominal, ['nilai_diskon' => 10001])))
    && transactionRejects(409, fn () => $engine->create($fixture->other, $firstKey, $nominal))
    && $create($nominal)['id_transaksi'] !== $first['id_transaksi'], 'Fingerprint normal, perubahan isi ditolak, kunci terikat admin dan kunci baru membuat operasi baru');

$faultKey = $key(TransactionService::CREATE);
$countSales = fn (): int => (int) $fixture->query('SELECT COUNT(*) FROM transaksi WHERE id_user = ?', [$user])->fetchColumn();
$beforeCreating = $countSales();
$db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [FailingTransactionStatement::class]);
try {
    $engine->create($user, $faultKey, $service);
    throw new LogicException('Pembuatan seharusnya terhenti sebelum commit.');
} catch (PDOException $error) {
    expectTransaction($error->getMessage() === 'Kegagalan INSERT detail fixture.' && !$fixture->keySaved($faultKey)
        && $countSales() === $beforeCreating, 'Kegagalan INSERT detail me-rollback header, nomor sementara dan hasil idempotensi');
} finally {
    $db->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PDOStatement::class]);
}
expectTransaction(!$engine->create($user, $faultKey, $service)['diulang'] && $countSales() === $beforeCreating + 1,
    'Retry kunci pembuatan setelah rollback menyimpan satu transaksi');

$percent = $header($create($service + ['tipe_diskon' => 'persen', 'nilai_diskon' => '10.00']));
$noDiscount = $header($create($service));
$full = $header($create($service + ['tipe_diskon' => 'persen', 'nilai_diskon' => '100.00']));
$fraction = ['tipe' => 'jasa', 'id_jasa' => $fixtureData['odd'], 'qty' => 1, 'harga_dilihat' => '105.51'];
$rounded = $header($create(array_replace($service, ['items' => [$fraction], 'tipe_diskon' => 'persen', 'nilai_diskon' => '10.00'])));
$halfUp = $header($create($service + ['tipe_diskon' => 'nominal', 'nilai_diskon' => '0.50']));
$free = $header($create(array_replace($service, ['items' => [array_replace($labor, ['id_jasa' => $fixtureData['zero'], 'harga_dilihat' => 0])]])));
expectTransaction([$percent['diskon'], $percent['total'], $noDiscount['total'], $full['total'], $full['status_pembayaran'],
    $rounded['subtotal'], $rounded['diskon'], $rounded['total'], $halfUp['diskon'], $free['total'], $free['status_pembayaran']]
    === ['21000.00', '189000.00', '210000.00', '0.00', 'lunas', '105.51', '11.00', '94.51', '1.00', '0.00', 'lunas']
    && !$engine->detail($free['id_transaksi'])['pembayaran'], 'Persen, nol, 100%, pecahan historis, half-up dan pelunasan nol tanpa pembayaran');
$huge = array_replace($labor, ['id_jasa' => $fixtureData['large'], 'harga_dilihat' => '9999999999999.99']);
foreach ([
    $service + ['tipe_diskon' => 'nominal', 'nilai_diskon' => '210000.01'],
    $service + ['tipe_diskon' => 'persen', 'nilai_diskon' => '100.01'],
    $service + ['tipe_diskon' => 'nominal', 'nilai_diskon' => '-1'],
    $service + ['tipe_diskon' => 'nominal', 'nilai_diskon' => '10000000000000.00'],
    array_replace($service, ['items' => [array_replace($huge, ['qty' => 2])]]),
    array_replace($service, ['items' => [$huge, $labor]]),
] as $bad) {
    transactionRejects(422, fn () => $create($bad));
}
expectTransaction(true, 'Diskon invalid, overflow subtotal item dan overflow jumlah subtotal ditolak');

$onlyPart = $create(array_replace($service, ['items' => [$part]]));
$onlyLabor = $create(array_replace($service, ['items' => [$labor]]));
$customerRetail = $create($retail);
$anonymous = $create(array_replace($retail, ['id_pelanggan' => null]));
expectTransaction($header($onlyPart)['total'] === '160000.00' && $header($onlyLabor)['total'] === '50000.00'
    && $header($customerRetail)['id_kendaraan'] === null && $header($anonymous)['nama_pelanggan'] === null
    && $header($anonymous)['status_pembayaran'] === 'belum_bayar', 'Servis jasa saja atau barang saja dan retail pelanggan atau anonim tersimpan');
foreach ([
    array_replace($retail, ['items' => [$labor]]),
    array_replace($retail, ['id_kendaraan' => $fixtureData['vehicle']]),
    array_replace($service, ['id_pelanggan' => 2147483647]),
    array_replace($service, ['id_pelanggan' => $fixtureData['inactiveCustomer']]),
    array_replace($service, ['id_pelanggan' => $fixtureData['otherCustomer']]),
    array_replace($service, ['id_kendaraan' => 2147483647]),
    array_replace($service, ['id_kendaraan' => $fixtureData['inactiveVehicle']]),
    array_replace($service, ['items' => []]),
    array_replace($service, ['items' => [array_replace($labor, ['id_jasa' => 2147483647])]]),
    array_replace($service, ['items' => [array_replace($labor, ['id_jasa' => $fixtureData['inactiveLabor']])]]),
    array_replace($service, ['items' => [array_replace($part, ['id_sparepart' => $fixtureData['inactivePart']])]]),
    array_replace($service, ['items' => [$part + ['id_jasa' => $fixtureData['labor']]]]),
    ...array_map(fn ($qty): array => array_replace($service, ['items' => [array_replace($part, ['qty' => $qty])]]), [0, -1, 1.5, '1.5']),
] as $bad) {
    transactionRejects(422, fn () => $create($bad));
}
expectTransaction(true, 'Relasi pemilik, master nonaktif atau hilang, kategori dan FK item, serta kuantitas invalid ditolak');

$stockSale = $create(array_replace($service, ['items' => [array_replace($part, ['qty' => 3])]]));
$saleId = $stockSale['id_transaksi'];
$lineId = $stockSale['hasil']['id_detail'][0];
$initialUse = $fresh($saleId) + ['konfirmasi' => true, 'pemakaian' => [['id_detail' => $lineId, 'jumlah' => 2]]];
$useKey = $key(TransactionService::USE_STOCK);
$engine->recordUsage($user, $useKey, $initialUse);
expectTransaction($fixture->stock($oil) === ['stok' => 5, 'nilai' => '300000.00', 'keluar' => 1]
    && $engine->detail($saleId)['items'][0]['total_hpp'] === '100000.00'
    && $engine->recordUsage($user, $useKey, $initialUse)['diulang'], 'Pemakaian bertahap 2 unit HPP Rp100.000 dan replay pemakaian');
expectTransaction(transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT),
    $fresh($saleId) + ['items' => [['id_detail' => $lineId, 'qty' => 2]]]))
    && transactionRejects(409, fn () => $engine->recordUsage($user, $key(TransactionService::USE_STOCK),
        $fresh($saleId) + ['konfirmasi' => true, 'pemakaian' => [['id_detail' => $lineId, 'jumlah' => 2]]])),
    'Edit bebas terkunci setelah alokasi dan pemakaian berlebih ditolak');
$finishKey = $key(TransactionService::COMPLETE);
$finishing = $fresh($saleId) + ['konfirmasi' => true];
$completed = $engine->complete($user, $finishKey, $finishing);
$after = $engine->detail($saleId);
expectTransaction($fixture->stock($oil) === ['stok' => 4, 'nilai' => '240000.00', 'keluar' => 2]
    && $after['items'][0]['total_hpp'] === '160000.00' && $after['items'][0]['qty_digunakan'] === 3
    && $after['transaksi']['status_transaksi'] === 'selesai' && $after['transaksi']['status_pembayaran'] === 'belum_bayar'
    && $after['transaksi']['tanggal_selesai'] === $completed['hasil']['tanggal_selesai'] && $after['pembayaran'] === []
    && !(int) $fixture->query('SELECT COUNT(*) FROM jadwal_servis WHERE id_transaksi = ?', [$saleId])->fetchColumn()
    && $engine->complete($user, $finishKey, $finishing)['diulang'], 'Completion hanya mengambil sisa satu unit, HPP Rp160.000, saldo Rp240.000 dan replay aman');

$badQtySale = $create(array_replace($retail, ['items' => [$part, ['tipe' => 'sparepart', 'id_sparepart' => $fixtureData['small'],
    'qty' => 2, 'harga_dilihat' => '1000.00']]]));
$badQtyId = $badQtySale['id_transaksi'];
$retryKey = $key(TransactionService::COMPLETE);
$before = $fixture->stock($oil);
expectTransaction(transactionRejects(422, fn () => $engine->complete($user, $retryKey, $fresh($badQtyId) + ['konfirmasi' => true]))
    && $fixture->stock($oil) === $before && $fixture->keySaved($retryKey) === 0
    && $engine->detail($badQtyId)['transaksi']['status_transaksi'] === 'proses' && !$engine->detail($badQtyId)['alokasi'],
    'Kegagalan stok SKU kedua me-rollback SKU pertama, status, HPP dan hasil idempotensi');
$multi = $fixture->part('MULTI', 2000, [1 => 500]);
$multiSale = $create(array_replace($retail, ['items' => [
    ['tipe' => 'sparepart', 'id_sparepart' => $multi, 'qty' => 1, 'harga_dilihat' => 2000],
    ['tipe' => 'sparepart', 'id_sparepart' => $fixtureData['small'], 'qty' => 1, 'harga_dilihat' => 1000],
]]));
$multiId = $multiSale['id_transaksi'];
$usedAll = $engine->recordUsage($user, $key(TransactionService::USE_STOCK), $fresh($multiId) + ['konfirmasi' => true,
    'pemakaian' => array_map(static fn (int $id): array => ['id_detail' => $id, 'jumlah' => 1], $multiSale['hasil']['id_detail'])]);
$settled = $engine->complete($user, $key(TransactionService::COMPLETE), $fresh($multiId) + ['konfirmasi' => true]);
expectTransaction(count($usedAll['hasil']['id_mutasi']) === 2 && $settled['hasil']['id_mutasi'] === []
    && $fixture->stock($multi)['stok'] === 0 && $fixture->stock($fixtureData['small'])['stok'] === 0,
    'Pemakaian dua SKU sekaligus berhasil dan completion tidak mengalokasikan kembali detail yang sudah penuh');
$anonId = $anonymous['id_transaksi'];
$anonLine = $anonymous['hasil']['id_detail'][0];
$lookup = new TransactionOptionsService($db);
$ambiguous = $fixture->part('AMBIGUOUS', 1000);
$otherCode = $fixture->part('LEGACY', 1000);
$ambiguousCode = $fixture->query('SELECT kode_sparepart FROM sparepart WHERE id_sparepart = ?', [$ambiguous])->fetchColumn();
$fixture->query('UPDATE sparepart SET kode_sparepart = ? WHERE id_sparepart = ?', [$ambiguousCode . ' ', $otherCode]);
expectTransaction(transactionRejects(409, fn () => $lookup->search(['kode_sparepart' => $ambiguousCode]))
    && transactionRejects(422, fn () => $lookup->search(['kode_sparepart' => "A\0B"]))
    && transactionRejects(422, fn () => $lookup->search(['kode_sparepart' => ['kode']])),
    'Pencarian exact menolak kode historis ambigu, karakter kontrol dan input nonteks');
$isolatedPart = $fixture->part('RETAIL-FREE', 0, [3 => 100]);
$freeLine = ['tipe' => 'sparepart', 'id_sparepart' => $isolatedPart, 'qty' => 1, 'harga_dilihat' => 0];
$registeredFree = $create(array_replace($retail, ['items' => [$freeLine]]));
$freeId = $registeredFree['id_transaksi'];
$engine->complete($user, $key(TransactionService::COMPLETE), $fresh($freeId) + ['konfirmasi' => true]);
expectTransaction($header($registeredFree)['status_pembayaran'] === 'lunas' && $header($registeredFree)['status_transaksi'] === 'selesai'
    && $engine->detail($freeId)['pembayaran'] === [] && $fixture->stock($isolatedPart)['stok'] === 2,
    'Retail pelanggan dengan SKU Rp0 selesai dengan FIFO tanpa baris pembayaran');
$falselyPaid = $create(array_replace($retail, ['id_pelanggan' => null]));
$unpaidId = $falselyPaid['id_transaksi'];
$fixture->query("UPDATE transaksi SET status_pembayaran = 'lunas' WHERE id_transaksi = ?", [$unpaidId]);
$stockBefore = $fixture->stock($oil);
foreach ([false, true] as $partialPayment) {
    if ($partialPayment) {
        $fixture->query("INSERT INTO pembayaran (id_transaksi, id_user, jenis, tanggal, metode, jumlah)
            VALUES (?, ?, 'pembayaran', NOW(), 'transfer', 500)", [$unpaidId, $user]);
    }
    transactionRejects(409, fn () => $engine->complete($user, $key(TransactionService::COMPLETE), $fresh($unpaidId) + ['konfirmasi' => true]));
    transactionRejects(409, fn () => $engine->recordUsage($user, $key(TransactionService::USE_STOCK), $fresh($unpaidId)
        + ['konfirmasi' => true, 'pemakaian' => [['id_detail' => $falselyPaid['hasil']['id_detail'][0], 'jumlah' => 1]]]));
}
expectTransaction($fixture->stock($oil) === $stockBefore && $engine->detail($unpaidId)['alokasi'] === [],
    'Badge Lunas tanpa pembayaran atau dengan pembayaran sebagian ditolak pada kedua jalur alokasi');
$retailEdit = static fn (array $sale): array => $fresh($sale['id_transaksi'])
    + ['items' => [['id_detail' => $sale['hasil']['id_detail'][0], 'qty' => 1]]];
transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $retailEdit($falselyPaid)));
transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $retailEdit($registeredFree)));
$canceledRetail = $create(array_replace($retail, ['items' => [$freeLine]]));
$fixture->query("UPDATE transaksi SET status_transaksi = 'batal', tanggal_batal = NOW(), alasan_batal = 'Fixture'
    WHERE id_transaksi = ?", [$canceledRetail['id_transaksi']]);
transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $retailEdit($canceledRetail)));
$partiallyUsed = $create(array_replace($retail, ['items' => [array_replace($freeLine, ['qty' => 2])]]));
$beforeUsage = $retailEdit($partiallyUsed);
$engine->recordUsage($user, $key(TransactionService::USE_STOCK), $fresh($partiallyUsed['id_transaksi']) + ['konfirmasi' => true,
    'pemakaian' => [['id_detail' => $partiallyUsed['hasil']['id_detail'][0], 'jumlah' => 1]]]);
transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $retailEdit($partiallyUsed)));
transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $beforeUsage));
$engine->complete($user, $key(TransactionService::COMPLETE), $fresh($partiallyUsed['id_transaksi']) + ['konfirmasi' => true]);
expectTransaction($fixture->stock($isolatedPart)['stok'] === 0 && $engine->detail($partiallyUsed['id_transaksi'])['items'][0]['qty_digunakan'] === 2,
    'Retail dengan pembayaran, alokasi, versi lama, Selesai atau Batal menolak edit. Completion bertahap mengalokasikan sisa');
$draft = $fresh($anonId) + ['items' => [['id_detail' => $anonLine, 'qty' => 1]]];
foreach (['jenis' => 'servis', 'id_kendaraan' => $fixtureData['vehicle'], 'id_pelanggan' => $fixtureData['customer']] as $field => $value) {
    transactionRejects(422, fn () => $engine->edit($user, $key(TransactionService::EDIT), $draft + [$field => $value]));
}
transactionRejects(422, fn () => $create(array_replace($retail, ['id_pelanggan' => $fixtureData['inactiveCustomer']])));
expectTransaction($header($anonymous)['jenis'] === 'retail' && $header($anonymous)['nama_pelanggan'] === null,
    'Identitas dan snapshot retail tidak dapat diganti melalui edit, pelanggan baru harus aktif');
$freeAnonPart = $fixture->part('ANON-FREE', 0, [1 => 100]);
$zeroAnon = $create(array_replace($retail, ['id_pelanggan' => null,
    'items' => [array_replace($freeLine, ['id_sparepart' => $freeAnonPart])]]));
$zeroId = $zeroAnon['id_transaksi'];
expectTransaction(transactionRejects(409, fn () => $engine->complete($user, $key(TransactionService::COMPLETE), $fresh($anonId) + ['konfirmasi' => true]))
    && transactionRejects(409, fn () => $engine->recordUsage($user, $key(TransactionService::USE_STOCK), $fresh($anonId)
        + ['konfirmasi' => true, 'pemakaian' => [['id_detail' => $anonLine, 'jumlah' => 1]]]))
    && transactionRejects(422, fn () => $engine->complete($user, $key(TransactionService::COMPLETE),
        $fresh($zeroId))), 'Retail anonim positif memerlukan pelunasan dan retail anonim Rp0 memerlukan konfirmasi eksplisit');
$engine->complete($user, $key(TransactionService::COMPLETE), $fresh($zeroId) + ['konfirmasi' => true]);
expectTransaction($header($zeroAnon)['status_transaksi'] === 'selesai' && $engine->detail($zeroId)['pembayaran'] === []
    && $fixture->stock($freeAnonPart)['stok'] === 0, 'Retail anonim Rp0 dapat diserahkan dengan FIFO tanpa pembayaran');
$fixture->pay($anonId, '160000.00');
$engine->complete($user, $key(TransactionService::COMPLETE), $fresh($anonId) + ['konfirmasi' => true]);
expectTransaction($engine->detail($anonId)['transaksi']['status_transaksi'] === 'selesai'
    && $engine->detail($anonId)['pembayaran'][0]['jumlah'] === '160000.00', 'Retail anonim dengan bukti pembayaran aktual positif dari fixture dapat selesai');

$fixture->query('UPDATE sparepart SET harga_jual = 90000, nama_sparepart = CONCAT(nama_sparepart, ?) WHERE id_sparepart = ?', [' Baru', $oil]);
$editId = $first['id_transaksi'];
$loan = $first['hasil']['id_detail'][0];
$old = $engine->detail($editId);
$editKey = $key(TransactionService::EDIT);
$edit = $fresh($editId) + ['items' => [['id_detail' => $loan, 'qty' => 3], $part]];
expectTransaction(transactionRejects(409, fn () => $engine->edit($user, $editKey, $edit)) && !$fixture->keySaved($editKey),
    'Harga basi saat item baru ditambahkan memerlukan konfirmasi dan tidak mengikat hasil gagal');
$edit['items'][1]['harga_dilihat'] = '90000.00';
$engine->edit($user, $editKey, $edit);
$fixture->query('UPDATE kendaraan SET no_polisi = ?, id_pelanggan = ? WHERE id_kendaraan = ?',
    ['B' . $fixtureData['vehicle'] . ' BARU', $fixtureData['otherCustomer'], $fixtureData['vehicle']]);
$fixture->query('UPDATE pelanggan SET nama_pelanggan = CONCAT(nama_pelanggan, ?) WHERE id_pelanggan = ?', [' Baru', $fixtureData['customer']]);
$changed = $engine->detail($editId);
expectTransaction(count($changed['items']) === 2 && $changed['items'][0]['nama_item'] === $old['items'][0]['nama_item']
    && array_column($changed['items'], 'harga') === ['80000.00', '90000.00'] && $changed['transaksi']['total'] === '420000.00'
    && $changed['transaksi']['no_polisi'] === $old['transaksi']['no_polisi']
    && $changed['transaksi']['nama_pelanggan'] === $old['transaksi']['nama_pelanggan'],
    'Edit menghapus jasa bebas histori, mempertahankan snapshot lama dan menyimpan baris SKU baru pada harga Rp90.000');
$fixture->pay($editId, '10000.00');
expectTransaction(transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $fresh($editId)
    + ['items' => [['id_detail' => $loan, 'qty' => 1]]])), 'Pembayaran fixture mengunci edit bebas');

$correctionPart = $fixture->part('CORRECTION', 5000, [2 => 1000, 4 => 2000]);
$correct = $create(array_replace($retail, ['items' => [['tipe' => 'sparepart', 'id_sparepart' => $correctionPart, 'qty' => 3, 'harga_dilihat' => 5000]]]));
$correctId = $correct['id_transaksi'];
$correctLine = $correct['hasil']['id_detail'][0];
$estimate = (new FifoService($db, new InventoryRepository($db)))->estimate($correctionPart, 2);
$engine->recordUsage($user, $key(TransactionService::USE_STOCK), $fresh($correctId) + ['konfirmasi' => true,
    'pemakaian' => [['id_detail' => $correctLine, 'jumlah' => 3]]]);
$origins = $engine->detail($correctId)['alokasi'];
$correction = ['id_detail' => $correctLine, 'konfirmasi' => true, 'alasan' => 'Fixture koreksi fisik', 'sesuaikan_tagihan' => true];
$engine->correctIncrease($user, $key(TransactionService::INCREASE), $fresh($correctId) + $correction + ['jumlah' => 1]);
$return = $fresh($correctId) + $correction + ['alokasi_asal' => [
    ['id_alokasi_asal' => $origins[0]['id_alokasi'], 'jumlah' => 1], ['id_alokasi_asal' => $origins[1]['id_alokasi'], 'jumlah' => 1],
]];
$returnKey = $key(TransactionService::RETURN_STOCK);
$engine->correctReturn($user, $returnKey, $return);
$correctionResult = $engine->detail($correctId);
$line = $correctionResult['items'][0];
expectTransaction([$line['qty'], $line['harga'], $line['qty_keluar'], $line['qty_kembali'], $line['total_hpp']] === [2, '5000.00', 4, 2, '3000.00']
    && count($correctionResult['alokasi']) === 5 && $engine->correctReturn($user, $returnKey, $return)['diulang']
    && $correctionResult['transaksi']['total'] === '10000.00', 'Koreksi menambah satu keluar, kembali ke dua batch asal, HPP neto Rp3.000, histori utuh');
expectTransaction(transactionRejects(409, fn () => $engine->correctReturn($user, $key(TransactionService::RETURN_STOCK),
    $fresh($correctId) + $correction + ['alokasi_asal' => [['id_alokasi_asal' => $origins[0]['id_alokasi'], 'jumlah' => 2]]]))
    && transactionRejects(409, fn () => $engine->correctIncrease($user, $key(TransactionService::INCREASE),
        $fresh($saleId) + ['id_detail' => $lineId, 'konfirmasi' => true, 'alasan' => 'Fixture', 'jumlah' => 1])),
    'Pengembalian berlebih dan koreksi pada transaksi selesai ditolak');
$estimateSale = $create(array_replace($retail, ['items' => [['tipe' => 'sparepart', 'id_sparepart' => $correctionPart, 'qty' => 2, 'harga_dilihat' => 5000]]]));
expectTransaction(transactionRejects(409, fn () => $engine->recordUsage($user, $key(TransactionService::USE_STOCK),
    $fresh($estimateSale['id_transaksi']) + ['konfirmasi' => true, 'pemakaian' => [
        ['id_detail' => $estimateSale['hasil']['id_detail'][0], 'jumlah' => 2, 'estimasi' => $estimate['fingerprint']],
    ]])), 'Komposisi FIFO yang berubah menyebabkan 409 sebelum penyimpanan');
$fixture->pay($correctId, '10000.00');
expectTransaction(transactionRejects(409, fn () => $engine->correctReturn($user, $key(TransactionService::RETURN_STOCK),
    $fresh($correctId) + $correction + ['alokasi_asal' => [['id_alokasi_asal' => $origins[0]['id_alokasi'], 'jumlah' => 1]]]))
    && $engine->detail($correctId)['items'][0]['total_hpp'] === '3000.00', 'Koreksi setelah pembayaran ditolak dan mempertahankan alokasi serta HPP');

$cancel = $onlyLabor['id_transaksi'];
$fixture->query("UPDATE transaksi SET status_transaksi = 'batal', tanggal_batal = NOW(), alasan_batal = 'Fixture' WHERE id_transaksi = ?", [$cancel]);
expectTransaction(transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $fresh($cancel)
    + ['items' => [['id_detail' => $onlyLabor['hasil']['id_detail'][0], 'qty' => 1]]]))
    && transactionRejects(409, fn () => $engine->edit($user, $key(TransactionService::EDIT), $fresh($saleId)
        + ['items' => [['id_detail' => $lineId, 'qty' => 1]]])), 'Selesai dan Batal menolak edit');

$tokenService = new PersistentIdempotencyService($db);
$failure = $tokenService->issue('fixture.rollback', $user);
try {
    $tokenService->execute('fixture.rollback', $user, $failure, ['stok'], function () use ($fixture, $oil): never {
        $fixture->query('UPDATE sparepart SET stok = stok - 1 WHERE id_sparepart = ?', [$oil]);
        throw new LogicException('Fixture gagal sebelum commit.');
    });
    throw new RuntimeException('Operasi fixture seharusnya gagal.');
} catch (LogicException $error) {
    expectTransaction($error->getMessage() === 'Fixture gagal sebelum commit.' && !$fixture->keySaved($failure)
        && $fixture->stock($oil)['stok'] === 2, 'Exception setelah penulisan bisnis sebelum commit mengembalikan data dan tidak menyimpan hasil');
}

return null;
