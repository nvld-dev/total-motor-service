# Checklist kesiapan rilis Phase 14

Gunakan checklist ini setelah review Phase 13.3 dan persetujuan untuk membuka Phase 14. Bukti teknis lokal tersedia di [TESTING](TESTING.md#phase-133--bug-fixing-final-regression--uat). Catat versi dan identitas target, penanggung jawab, hasil, serta lokasi bukti yang sudah disamarkan. Simpan kredensial, backup dan log terperinci di penyimpanan privat.

| Cek | Kriteria penerimaan di lingkungan target | Penanggung jawab dan bukti |
|---|---|---|
| [ ] Runtime hosting | Pilih PHP 8.3 yang masih didukung dan diperbarui, web server target serta library TLS yang terpatch. Catat versi aktual CLI dan SAPI web. | |
| [ ] Ekstensi PHP | Pastikan PDO, `pdo_mysql`, `mbstring` dan sesi aktif pada SAPI web. Cocokkan konfigurasi CLI untuk migrasi dan audit. Jalankan `tests/environment.php` pada salinan yang sesuai. | |
| [ ] MySQL atau MariaDB | Gunakan MySQL 8 yang didukung. Jika memilih MariaDB atau versi di luar lingkungan uji, verifikasi migration 001–004, 16 tabel InnoDB dengan `utf8mb4`, 130 atribut, 24 FK, 24 CHECK aktif, query SQL, transaksi dan locking pada staging. | |
| [ ] Apache atau web server target | Terapkan routing ke front controller dan aturan aset statis. Validasi konfigurasi, error page, rute API, virtual host, alias dan akses melalui host default. | |
| [ ] HTTPS dan TLS | Pasang sertifikat sah. Verifikasi hostname, chain, pembaruan, handshake, redirect HTTP dan konfigurasi reverse proxy jika dipakai. Pastikan aplikasi menerima sinyal HTTPS dari server tepercaya. | |
| [ ] Secure Cookie | Konfirmasi sesi produksi memakai Secure, HttpOnly, SameSite=Lax dan scope path yang sesuai pada HTTPS nyata. Cek rotasi ID, expiry dan logout. | |
| [ ] DocumentRoot `public/` | Verifikasi vhost dan penutupan listing direktori. Uji bahwa konfigurasi privat, backup, dokumentasi, tes, dotfiles dan storage tidak terlayani dari vhost maupun host default. | |
| [ ] Environment produksi | Tetapkan `APP_ENV=production`, DB yang sah, IDR dan WIB. Tempatkan rahasia di luar web root dengan akses terbatas. Pastikan showcase tidak tersedia. | |
| [ ] Akun DB dengan hak minimum | Gunakan akun runtime khusus, sumber koneksi terbatas dan kredensial unik. Tinjau grant terhadap kebutuhan aplikasi. Gunakan identitas terpisah untuk migrasi dan pemulihan. | |
| [ ] Administrator awal | Pemilik bengkel menyetujui akun administrator. Buat melalui seeder dan sampaikan kredensial unik secara privat. Verifikasi login dan pastikan akun dummy tidak ada di produksi. | |
| [ ] Debug dan error | Matikan debug dan `display_errors`. Verifikasi error publik generik serta log privat dengan akses dan retensi yang disetujui. | |
| [ ] Header keamanan | Verifikasi `DENY`, `frame-ancestors 'none'`, `no-referrer`, `nosniff`, `no-store` pada respons privat dan ketiadaan `X-Powered-By`. Tinjau banner server dan kebijakan HTTPS pada target. | |
| [ ] Permission dan log | Batasi akses tulis kode dan konfigurasi. PHP dapat menulis penyimpanan sesi, rate limit dan log privat sesuai kebutuhan. Atur access log agar parameter pribadi tidak tercatat, batasi akses dan tetapkan retensi. | |
| [ ] Pemisahan data | Gunakan skema, akun dan konfigurasi terpisah untuk pengembangan, test/UAT dan produksi. Cocokkan identitas skema tiap profil dan verifikasi skema target. | |
| [ ] Pengecualian data simulasi | Inventarisasi data operasional yang boleh dipindahkan, periksa relasi dan peroleh persetujuan pemilik. Kecualikan 12 nota simulasi dan dependensinya, fixture uji, akun dummy, manifest dan backup pengembangan. Siapkan produksi dari skema bersih atau sumber operasional yang sudah disetujui. | |
| [ ] Identitas resmi bengkel | Konfirmasi nama, alamat dan WhatsApp resmi bengkel (D10). Cocokkan pada nota dan pesan pengingat. | |
| [ ] Backup produksi | Tentukan jadwal, retensi, enkripsi dan lokasi privat. Ambil backup konsisten sebelum perubahan lalu verifikasi checksum serta akses pemulihan. | |
| [ ] Restore dan rollback | Latih pemulihan ke target terisolasi yang kompatibel. Cocokkan skema, checksum, nota, ledger dan FIFO, lalu jalankan smoke. Catat langkah rollback kode/runtime, strategi pemulihan database, pemicu, batas waktu dan penanggung jawab. Restore fixture lokal sudah lulus pada Phase 13.2. | |
| [ ] Artefak rilis | Gunakan checkpoint yang ditinjau dan aset hasil build. Verifikasi artefak bebas dari konfigurasi rahasia, data pribadi, dump, log dan fixture privat. | |
| [ ] Smoke setelah deployment | Cek login/logout, Dashboard, modul utama, aset, API, metode rute, proteksi berkas, TLS dan cookie. Verifikasi data awal. Terapkan rollback bila kriteria kritis gagal. | |
| [ ] UAT di target | Jalankan panduan UAT bersama administrator dan pemilik, termasuk printer, scanner, ponsel dan WhatsApp berizin bila diperlukan. Dokumentasikan hasil, temuan dan persetujuan sebelum penggunaan operasional. | |

Periksa dukungan dan patch dengan dokumentasi vendor saat versi target ditetapkan. [PHP Supported Versions](https://www.php.net/supported-versions.php) · [MySQL Release Notes](https://docs.oracle.com/cd/E17952_01/mysql-8.0-relnotes-en) · [Apache HTTP Server Security](https://httpd.apache.org/security/vulnerabilities_24.html) · [OpenSSL Release Strategy](https://openssl-library.org/policies/releasestrat/)

## Keputusan rilis

| Isian | Hasil |
|---|---|
| Versi aplikasi dan target hosting | |
| Blocker yang ditutup dan referensi bukti | |
| Hasil smoke dan UAT target | |
| Hasil restore dan penanggung jawab rollback | |
| Persetujuan deployment dan tanggal | |
