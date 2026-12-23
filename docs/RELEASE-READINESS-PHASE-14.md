# Checklist kesiapan rilis lokal Phase 14

Target penggunaan adalah Laragon pada komputer bengkel melalui `http://total-motor-service-2.localhost`. Rilis v1.0.0 dan persetujuan pengguna mengikuti Phase 14.3. Simpan kredensial, backup dan log terperinci di penyimpanan privat.

| Status | Pemeriksaan | Bukti atau tindak lanjut |
|---|---|---|
| Lulus 14.1 | PHP dan ekstensi | CLI PHP 8.3.37, PDO MySQL, mbstring, zona waktu WIB dan bootstrap lulus. Login, sesi dan akses PDO melalui Apache lulus. |
| Lulus 14.1 | MySQL dan schema drift | MySQL 8.0.30, migration 001–004, 16 tabel InnoDB, 130 atribut, 24 FK, 24 CHECK aktif. Audit transaksi, FIFO dan finansial tanpa selisih. |
| Lulus 14.1 | Apache, rute, DocumentRoot dan loopback | Apache 2.4.54 memuat vhost manual dengan `public/`. IPv4 dan IPv6 loopback melayani aplikasi. Alamat LAN menerima 403. URL lama berhenti menyajikan rute dan aset. |
| Lulus 14.1 | Proteksi berkas privat | Vhost lokal dan host default pada port 80 serta listener HTTP 443 menolak akses konfigurasi, dotfiles, Git, skema, storage, dokumen dan file tes. |
| Lulus 14.1 | Administrator, cookie, logout dan CSRF | Akun aktif ID 1 dan hash dipertahankan. Login, rotasi ID, scope host, HttpOnly, SameSite=Lax, penolakan logout tanpa token dan invalidasi sesi lulus. |
| Lulus 14.1 | Isolasi data dan backup | Hanya skema operasional proyek yang tersisa. Tiga dump masuk arsip NTFS privat, diverifikasi dengan restore terisolasi dan SHA-256. Skema uji dan restore sementara dibersihkan. |
| Lulus 14.1 | Smoke aplikasi kosong | Dashboard dengan enam KPI nol, 15 halaman modul, aset lokal, tema terang dan gelap, navigasi mobile, filter, pencarian, paginasi kosong dan dialog lulus. |
| Lulus 14.2 | Struktur proyek dan verifikasi terarah | Rute demo mengembalikan 404. Build, smoke, regresi terarah, arsip privat dan checksum operasional terverifikasi. [Arsip Phase 14.2](TESTING.md#arsip-historis) |
| Terbuka | Runtime, hak DB, log dan kebijakan backup | Tinjau patch runtime lokal, cakupan izin akun DB, retensi log, jadwal backup rutin, retensi arsip, salinan terpisah dan penanggung jawab pemulihan. Catat persetujuan pemilik bengkel. |
| Konfirmasi sebagian | Identitas bengkel D10 | Nama Total Motor Service 2 disetujui pada nota. Alamat dan WhatsApp resmi menunggu konfirmasi dan field disembunyikan selama kosong. |
| Belum Diuji | Perangkat dan UAT | Siapkan UAT bersama administrator dan pemilik. Perangkat fisik belum tersedia. [Panduan UAT dan perangkat](UAT-PHASE-13-3.md) |
| Lulus 14.3 | Regresi, Chrome, database dan arsip | 31 suite lulus. Chrome mencakup tujuh viewport dan dua tema. Database bersih dengan checksum identik. Toolkit disimpan di arsip privat. [Laporan Phase 14.3](PHASE-14.3.md) |
| Lulus 14.3 | Restart Laragon | Apache dan MySQL aktif setelah restart oleh pengguna. Smoke HTTP, migration dan checksum operasional lulus. |
| Disetujui | Penetapan rilis lokal v1.0.0 | Pengguna menyetujui commit dan annotated tag lokal dengan UAT, perangkat fisik, alamat dan WhatsApp resmi yang masih tertunda. [Laporan Phase 14.3](PHASE-14.3.md) |

Bukti teknis dan batas uji lokal tercatat di TESTING. Panduan UAT tetap menjadi acuan verifikasi pengguna. [Bukti Phase 14.1](TESTING.md#arsip-historis) · [Panduan UAT](UAT-PHASE-13-3.md)
