<?php
declare(strict_types=1);

use App\Controllers\ShowcaseController;
use App\Helpers\WebResponse;

$home = static function (?array $account): void {
    WebResponse::redirect($account === null ? '/login' : '/dashboard');
};
$showcase = static function () use ($config): void {
    ShowcaseController::show($config);
};

return [
    '/' => [
        'access' => 'optional',
        'methods' => ['GET' => $home, 'HEAD' => $home],
    ],
    '/login' => [
        'access' => 'guest',
        'methods' => ['GET' => $authController->show(...), 'HEAD' => $authController->show(...), 'POST' => $authController->login(...)],
        'csrfFailure' => $authController->csrfFailure(...),
    ],
    '/dashboard' => [
        'methods' => ['GET' => $dashboard->show(...), 'HEAD' => $dashboard->show(...)],
    ],
    '/api/dashboard' => [
        'methods' => ['GET' => $dashboard->index(...), 'HEAD' => $dashboard->index(...)],
    ],
    '/pelanggan' => [
        'methods' => ['GET' => $customers->index(...), 'HEAD' => $customers->index(...), 'POST' => $customers->create(...)],
    ],
    '/pelanggan/cari' => [
        'methods' => ['POST' => $customers->search(...)],
    ],
    '/pelanggan/rekaman' => [
        'methods' => [
            'GET' => $customers->detail(...), 'HEAD' => $customers->detail(...),
            'PATCH' => $customers->update(...), 'DELETE' => $customers->delete(...),
        ],
    ],
    '/pelanggan/status' => [
        'methods' => ['PATCH' => $customers->status(...)],
    ],
    '/kendaraan' => [
        'methods' => ['GET' => $vehicles->index(...), 'HEAD' => $vehicles->index(...), 'POST' => $vehicles->create(...)],
    ],
    '/kendaraan/cari' => [
        'methods' => ['POST' => $vehicles->search(...)],
    ],
    '/kendaraan/pemilik' => [
        'methods' => ['POST' => $vehicles->owners(...)],
    ],
    '/kendaraan/rekaman' => [
        'methods' => [
            'GET' => $vehicles->detail(...), 'HEAD' => $vehicles->detail(...),
            'PATCH' => $vehicles->update(...), 'DELETE' => $vehicles->delete(...),
        ],
    ],
    '/kendaraan/pindah-pemilik' => [
        'methods' => ['PATCH' => $vehicles->transfer(...)],
    ],
    '/kendaraan/status' => [
        'methods' => ['PATCH' => $vehicles->status(...)],
    ],
    '/suku-cadang' => [
        'methods' => ['GET' => $spareparts->index(...), 'HEAD' => $spareparts->index(...), 'POST' => $spareparts->create(...)],
    ],
    '/suku-cadang/cari' => [
        'methods' => ['POST' => $spareparts->search(...)],
    ],
    '/suku-cadang/rekaman' => [
        'methods' => [
            'GET' => $spareparts->detail(...), 'HEAD' => $spareparts->detail(...),
            'PATCH' => $spareparts->update(...), 'DELETE' => $spareparts->delete(...),
        ],
    ],
    '/suku-cadang/status' => [
        'methods' => ['PATCH' => $spareparts->status(...)],
    ],
    '/jasa-servis' => [
        'methods' => ['GET' => $serviceItems->index(...), 'HEAD' => $serviceItems->index(...), 'POST' => $serviceItems->create(...)],
    ],
    '/jasa-servis/cari' => [
        'methods' => ['POST' => $serviceItems->search(...)],
    ],
    '/jasa-servis/rekaman' => [
        'methods' => [
            'GET' => $serviceItems->detail(...), 'HEAD' => $serviceItems->detail(...),
            'PATCH' => $serviceItems->update(...), 'DELETE' => $serviceItems->delete(...),
        ],
    ],
    '/jasa-servis/status' => [
        'methods' => ['PATCH' => $serviceItems->status(...)],
    ],
    '/persediaan' => [
        'methods' => ['GET' => $inventory->index(...), 'HEAD' => $inventory->index(...), 'POST' => $inventory->receive(...)],
    ],
    '/persediaan/cari' => [
        'methods' => ['POST' => $inventory->search(...)],
    ],
    '/persediaan/batch/cari' => [
        'methods' => ['POST' => $inventory->searchBatches(...)],
    ],
    '/persediaan/mutasi' => [
        'methods' => ['GET' => $inventory->movement(...), 'HEAD' => $inventory->movement(...)],
    ],
    '/persediaan/batch' => [
        'methods' => ['GET' => $inventory->batch(...), 'HEAD' => $inventory->batch(...)],
    ],
    '/persediaan/suku-cadang' => [
        'methods' => ['POST' => $inventory->parts(...)],
    ],
    '/persediaan/formulir' => [
        'methods' => ['POST' => $inventory->issueKey(...)],
    ],
    '/persediaan/keluar' => [
        'methods' => ['POST' => $inventory->issue(...)],
    ],
    '/persediaan/keluar/formulir' => [
        'methods' => ['POST' => $inventory->stockOutKey(...)],
    ],
    '/persediaan/keluar/suku-cadang' => [
        'methods' => ['POST' => $inventory->issueParts(...)],
    ],
    '/persediaan/keluar/estimasi' => [
        'methods' => ['POST' => $inventory->estimateIssue(...)],
    ],
    '/pengelolaan-harga' => [
        'methods' => ['GET' => $prices->index(...), 'HEAD' => $prices->index(...)],
    ],
    '/pengelolaan-harga/cari' => [
        'methods' => ['POST' => $prices->index(...)],
    ],
    '/pengelolaan-harga/rekaman' => [
        'methods' => ['GET' => $prices->detail(...), 'HEAD' => $prices->detail(...), 'PATCH' => $prices->update(...)],
    ],
    '/pengelolaan-harga/formulir' => [
        'methods' => ['POST' => $prices->form(...)],
    ],
    '/pengelolaan-harga/riwayat' => [
        'methods' => ['GET' => $prices->history(...), 'HEAD' => $prices->history(...)],
    ],
    '/pengelolaan-harga/riwayat/cari' => [
        'methods' => ['POST' => $prices->history(...)],
    ],
    '/pengelolaan-harga/riwayat/rekaman' => [
        'methods' => ['GET' => $prices->historyDetail(...), 'HEAD' => $prices->historyDetail(...)],
    ],
    '/riwayat-servis' => [
        'methods' => ['GET' => $serviceHistory->index(...), 'HEAD' => $serviceHistory->index(...)],
    ],
    '/riwayat-servis/cari' => [
        'methods' => ['POST' => $serviceHistory->search(...)],
    ],
    '/riwayat-servis/detail' => [
        'methods' => ['GET' => $serviceHistory->detail(...), 'HEAD' => $serviceHistory->detail(...)],
    ],
    '/pengingat-servis' => [
        'methods' => ['GET' => $reminders->page(...), 'HEAD' => $reminders->page(...)],
    ],
    '/api/pengingat-servis' => [
        'methods' => ['GET' => $reminders->index(...), 'HEAD' => $reminders->index(...)],
    ],
    '/api/pengingat-servis/cari' => [
        'methods' => ['POST' => $reminders->search(...)],
    ],
    '/api/pengingat-servis/rekaman' => [
        'methods' => ['GET' => $reminders->detail(...), 'HEAD' => $reminders->detail(...)],
    ],
    '/api/pengingat-servis/riwayat' => [
        'methods' => ['GET' => $reminders->history(...), 'HEAD' => $reminders->history(...)],
    ],
    '/api/pengingat-servis/preview' => [
        'methods' => ['POST' => $reminders->preview(...)],
    ],
    '/api/pengingat-servis/buka-whatsapp' => [
        'methods' => ['POST' => $reminders->openWhatsApp(...)],
    ],
    '/api/pengingat-servis/konfirmasi' => [
        'methods' => ['POST' => $reminders->confirm(...)],
    ],
    '/api/pengingat-servis/pemulihan' => [
        'methods' => ['POST' => $reminders->recovery(...)],
    ],
    '/pengeluaran' => [
        'methods' => ['GET' => $expenses->index(...), 'HEAD' => $expenses->index(...), 'POST' => $expenses->create(...)],
    ],
    '/pengeluaran/cari' => [
        'methods' => ['POST' => $expenses->search(...)],
    ],
    '/pengeluaran/formulir' => [
        'methods' => ['POST' => $expenses->form(...)],
    ],
    '/pengeluaran/rekaman' => [
        'methods' => ['PATCH' => $expenses->update(...)],
    ],
    '/laporan' => [
        'methods' => ['GET' => $financialReports->page(...), 'HEAD' => $financialReports->page(...)],
    ],
    '/api/laporan' => [
        'methods' => ['GET' => $financialReports->index(...), 'HEAD' => $financialReports->index(...)],
    ],
    '/transaksi' => [
        'methods' => ['GET' => $transactionPages->index(...), 'HEAD' => $transactionPages->index(...)],
    ],
    '/transaksi/cari' => [
        'methods' => ['POST' => $transactionPages->filter(...)],
    ],
    '/transaksi/servis/baru' => [
        'methods' => ['GET' => $transactionPages->create(...), 'HEAD' => $transactionPages->create(...)],
    ],
    '/transaksi/baru' => [
        'methods' => ['GET' => $transactionPages->choose(...), 'HEAD' => $transactionPages->choose(...)],
    ],
    '/transaksi/retail/baru' => [
        'methods' => ['GET' => $transactionPages->createRetail(...), 'HEAD' => $transactionPages->createRetail(...)],
    ],
    '/transaksi/retail/edit' => [
        'methods' => ['GET' => $transactionPages->editRetail(...), 'HEAD' => $transactionPages->editRetail(...)],
    ],
    '/transaksi/detail' => [
        'methods' => ['GET' => $transactionPages->detail(...), 'HEAD' => $transactionPages->detail(...)],
    ],
    '/transaksi/nota' => [
        'methods' => ['GET' => $receipts->show(...), 'HEAD' => $receipts->show(...)],
    ],
    '/transaksi/servis/edit' => [
        'methods' => ['GET' => $transactionPages->edit(...), 'HEAD' => $transactionPages->edit(...)],
    ],
    '/api/transaksi/pilihan' => [
        'methods' => ['POST' => $transactionPages->options(...)],
    ],
    '/api/transaksi' => [
        'methods' => ['GET' => $transactions->index(...), 'HEAD' => $transactions->index(...), 'POST' => $transactions->create(...)],
    ],
    '/api/transaksi/cari' => [
        'methods' => ['POST' => $transactions->search(...)],
    ],
    '/api/transaksi/rekaman' => [
        'methods' => ['GET' => $transactions->detail(...), 'HEAD' => $transactions->detail(...), 'PATCH' => $transactions->edit(...)],
    ],
    '/api/transaksi/harga' => [
        'methods' => ['GET' => $transactions->quote(...), 'HEAD' => $transactions->quote(...)],
    ],
    '/api/transaksi/kunci' => [
        'methods' => ['POST' => $transactions->issueKey(...)],
    ],
    '/api/transaksi/kunci/status' => [
        'methods' => ['POST' => $transactions->keyStatus(...)],
    ],
    '/api/transaksi/kunci/tutup' => [
        'methods' => ['POST' => $transactions->retireKey(...)],
    ],
    '/api/transaksi/pemakaian' => [
        'methods' => ['POST' => $transactions->recordUsage(...)],
    ],
    '/api/transaksi/selesai' => [
        'methods' => ['POST' => $transactions->complete(...)],
    ],
    '/api/transaksi/pembayaran' => [
        'methods' => ['GET' => $transactions->payments(...), 'HEAD' => $transactions->payments(...),
            'POST' => $transactions->recordPayment(...)],
    ],
    '/api/transaksi/batal' => [
        'methods' => ['POST' => $transactions->cancel(...)],
    ],
    '/api/transaksi/refund' => [
        'methods' => ['POST' => $transactions->recordRefund(...)],
    ],
    '/api/transaksi/koreksi/tambah' => [
        'methods' => ['POST' => $transactions->correctIncrease(...)],
    ],
    '/api/transaksi/koreksi/kembali' => [
        'methods' => ['POST' => $transactions->correctReturn(...)],
    ],
    '/logout' => [
        'methods' => ['POST' => $authController->logout(...)],
    ],
    '/dev/ui' => [
        'environment' => 'local',
        'access' => 'public',
        'methods' => ['GET' => $showcase, 'HEAD' => $showcase],
    ],
];
