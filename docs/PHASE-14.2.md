# Laporan pembersihan Phase 14.2

**Baseline** `30de038` pada `main`. Working tree awal bersih. Kriteria penerimaan mengikuti PRD §4, §5, §7 dan §10 serta DESIGN §3, §4, §6 dan §8. Target operasional adalah Laragon di `http://total-motor-service-2.localhost` dan skema `total_motor_service_2`.

## Audit dan klasifikasi

| Kategori | Hasil audit |
|---|---|
| Wajib dipertahankan | Front controller `public/index.php` dan 83 rute aktif, controller, service, repository, model, helper dan view yang dipanggil, CSS/JS operasional, sumber build, konfigurasi runtime, migration 001–004, DBML, seeder, audit, sesi, log dan semua 74 berkas tes. PRD, desain, skema, keputusan, roadmap dan UAT tetap menjadi acuan. |
| Aman dibersihkan | Showcase dan rantai referensinya, stylesheet setup tanpa referensi, dua simbol Lucide tanpa pemanggil, 11 penanda direktori yang sekarang berisi file aktif, serta cache npm dan instalasi sementara parser DBML. |
| Diarsipkan | Dokumen historis, benchmark, screenshot, PDF, log pengujian, snapshot baseline, fixture hasil eksekusi, dump, ekspor DBML, bukti Phase 14.1 dan patch lokal. |
| Memerlukan persetujuan | Perubahan aturan bisnis/desain, migrasi, database operasional dan kredensial, perubahan konfigurasi global Laragon atau Windows, dan pelaksanaan Phase 14.3. |

Audit menelusuri rute ke controller, template dan impor JavaScript. Pemeriksaan meliputi simbol Lucide, pemakaian selector CSS termasuk nilai dinamis, penggunaan langsung dan transitif paket, pencarian kode debug, serta artefak yang memiliki pemanggil aktif. Kode auth/CSRF, logging operasional, transaksi, FIFO, idempotensi, snapshot dan perhitungan tetap mengikuti implementasi dan tes yang disetujui. Audit statis mencakup 223 berkas sumber PHP dan JavaScript operasional, build serta utilitas database sesudah cleanup. Penelusuran tidak menghasilkan kandidat tambahan yang dapat dibuktikan mati. [Aturan bisnis](PRD.md) · [Desain](DESIGN.md)

## Struktur proyek

| Lokasi | Sebelum | Sesudah |
|---|---|---|
| `app/` | Lapisan PHP, komponen bersama dan halaman demo | Lapisan PHP dan komponen operasional |
| `config/` dan `routes/` | Konfigurasi aktif dan rute demo | Konfigurasi aktif dan rute operasional |
| `database/` | Migrasi, skema, seeder, audit CLI dan penanda awal | Migrasi, skema, seeder dan audit CLI |
| `frontend/` dan `public/` | Sumber build, aset hasil build, script demo dan stylesheet setup lama | Sumber build, pemeriksa sintaks, front controller dan aset operasional |
| `docs/` dan `README.md` | Acuan aktif bercampur riwayat phase dan bukti lama | Acuan aktif, panduan operasional, matriks runner dan laporan fase |
| `storage/` | Runtime, browser toolkit, cache dan hasil pengembangan lama | Runtime dan dependensi browser yang dipakai suite |
| `tests/` | Runner, fixture dan audit | Seluruh runner, fixture dan audit dengan referensi Showcase disesuaikan |

## Berkas yang dihapus dari Git

- Demo dan aset khusus pengembangan. `app/Controllers/ShowcaseController.php`, `app/Views/pages/showcase.php`, `app/Views/pages/showcase-data.php`, `app/Views/partials/module-placeholder.php` dan `public/assets/js/showcase.js`.
- Aset fondasi lama. `public/assets/css/setup.css` tidak memiliki pemanggil di rute, template, stylesheet, JavaScript atau runner aktif.
- Penanda awal direktori. `app/Controllers/.gitkeep`, `app/Helpers/.gitkeep`, `app/Middleware/.gitkeep`, `app/Models/.gitkeep`, `app/Repositories/.gitkeep`, `app/Services/.gitkeep`, `app/Views/.gitkeep`, `database/migrations/.gitkeep`, `database/seeders/.gitkeep`, `public/assets/js/.gitkeep` dan `routes/.gitkeep`. Masing-masing direktori kini memiliki berkas aktif.
- Bukti historis. `docs/TESTING-PHASE-13-1.md` sudah disalin dan diverifikasi di arsip. Dokumen tetap tersedia dari checkpoint awal.

## Berkas yang diperbarui atau ditambahkan

| Area | Berkas |
|---|---|
| Routing | `routes/web.php` dan `app/Helpers/WebRouter.php` |
| View | `app/Views/layouts/{application,base}.php`, `app/Views/partials/{mobile-navigation,module-navigation,topbar}.php` dan `app/Views/components/{dialog,dropdown}.php` |
| Konfigurasi dan build | `.env.example`, `.gitignore`, `package.json`, `frontend/app.css`, `frontend/build-assets.mjs` dan `frontend/check-js.mjs` (baru) |
| Aset | `public/assets/css/app.css`, `public/assets/icons/lucide.svg`, serta `public/assets/js/{app,overlays}.js` |
| Pengujian | `tests/{authentication,field-focus-browser,kpi-browser,phase13-2-security}.mjs` dan `tests/development-simulation-audit.php` |
| Dokumentasi | `README.md` serta `docs/{DECISIONS,PROGRESS,ROADMAP,TESTING,RELEASE-READINESS-PHASE-14,UAT-PHASE-13-3,PHASE-14.2}.md`. Laporan Phase 14.2 merupakan berkas baru. |

Stylesheet hasil build menghapus selector `.showcase-grid`. Sprite menghapus `bell` dan `code-xml` setelah pengecekan pemanggil. Lima dependency langsung tetap dipakai. Tailwind dan CLI menghasilkan CSS, Lucide membentuk sprite, Fontsource menyalin empat bobot Poppins, dan Chart.js memakai `@kurkle/color` secara transitif. `package-lock.json`, favicon, gambar login, font, Chart.js dan lisensi vendor terverifikasi cocok dengan baseline. Instalasi parser historis `@dbml/core` dan cache-nya dibersihkan karena terpisah dari migrasi dan runner aktif. Playwright lokal tetap tersedia, dan `npm.cmd run check:js` kini memeriksa berkas frontend dan runner secara menyeluruh.

## Arsip privat

Lokasi `%LOCALAPPDATA%\TMS2-Archive\phase14-2-20261224-30de038`. Daftar lengkap per berkas tersedia di `manifest.json`, dengan nama, sumber, tujuan, ukuran dan SHA-256. Salinan historis mempertahankan path relatif asal. Arsip verifikasi Phase 14.2 memakai subfolder `verification/`. Izin NTFS arsip terbatas pada akun profil, SYSTEM dan Administrators. Folder backup asli Phase 14.1 tetap tersimpan pada lokasi sebelumnya.

| Kelompok historis | Isi |
|---|---|
| Dokumen | `README.md`, `docs/PROGRESS.md`, `docs/TESTING.md` dan `docs/TESTING-PHASE-13-1.md` pada baseline |
| Bukti browser dan benchmark | Isi historis `storage/ui-testing/`, di luar `node_modules/` |
| Backup dan audit | `storage/backups/`, `storage/dashboard-d3-simulation/`, `storage/phase14-1/`, dua dump `storage/phase13-2-restore-*/fixture.sql` dan `storage/drift-migrations/` |
| Validasi DBML | `storage/dbml-validation/export.sql` dan `storage/dbml-validation/mysql-metadata.json` |
| Bukti lepas | Dua snapshot `d3-development-*.json`, `drift-test.php`, tiga log `kpi-*.log`, `kpi-local-before-phase09-3.patch` dan `phase03-server.log` |

Sebanyak 1.847 berkas historis (123.477.239 byte) dan 348 berkas verifikasi baru (31.085.473 byte) disalin dan diverifikasi. Sebanyak 1.843 salinan artefak workspace dibersihkan setelah verifikasi ulang. Empat dokumen sumber dipadatkan atau ditarik dari working tree. Pembersihan cache mencakup 216 berkas cache npm, 40 berkas cache DBML dan 2.631 berkas instalasi parser DBML. Cache dan paket parser dapat dibuat ulang melalui versi historis dalam bukti uji. [Akses histori](TESTING.md#arsip-historis)

## Ukuran dan jumlah berkas

Ukuran dalam byte logis dari filesystem. Workspace mencakup konfigurasi lokal dan penyimpanan runtime. Direktori paket, metadata Git dan arsip diukur terpisah. Git diukur sebelum penulisan checkpoint.

| Lingkup | Berkas sebelum | Byte sebelum | Berkas sesudah | Byte sesudah |
|---|---:|---:|---:|---:|
| Workspace di luar ketiga `node_modules` dan `.git` | 2.474 | 240.003.502 | 382 | 2.978.700 |
| Dilacak Git | 352 | — | 336 | — |
| `node_modules/` | 7.724 | 87.602.776 | 7.724 | 87.602.776 |
| `storage/ui-testing/node_modules/` | 120 | 13.975.655 | 120 | 13.975.655 |
| `storage/dbml-validation/node_modules/` | 2.631 | 48.090.807 | 0 | 0 |
| `.git/` | 2.073 | 11.673.348 | 2.073 | 11.673.348 |
| Arsip privat seluruh phase | 5 | 258.496 | 2.201 | 156.056.277 |

## Verifikasi dan batas fase

Hasil lingkungan, build, syntax check, smoke HTTP, regresi Chrome serta audit database dirinci di dokumen pengujian. [Bukti uji Phase 14.2](TESTING.md#phase-142--source-code--project-structure-cleanup)

Database operasional diverifikasi baca-saja. Terdapat 16 tabel InnoDB, 130 atribut, 24 FK dan 24 CHECK aktif. Satu akun administrator aktif merupakan satu-satunya baris. Enam belas checksum data, definisi tabel termasuk penghitung AUTO_INCREMENT dan daftar skema sama dengan snapshot awal. Audit transaksi, FIFO, Dashboard dan 44 pemeriksaan rekonsiliasi finansial menghasilkan nol selisih.

Smoke autentikasi Chrome memakai akun dummy dan skema sementara. Vhost Laragon diperiksa untuk respons tamu, aset, status 404 demo dan isolasi direktori privat. Regresi 31 suite, UAT bengkel, printer thermal dan scanner fisik, pembaca layar, konfirmasi identitas D10 dan persetujuan rilis v1.0.0 menunggu Phase 14.3. [Checklist kesiapan lokal](RELEASE-READINESS-PHASE-14.md)
