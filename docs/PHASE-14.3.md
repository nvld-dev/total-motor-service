# Verifikasi akhir Total Motor Service 2 v1.0.0

Pemeriksaan menggunakan checkpoint awal `a4240cb` pada `main` dan target Laragon [total-motor-service-2.localhost](http://total-motor-service-2.localhost/).

## Verifikasi teknis

- Sebanyak 31 suite Phase 13.3 lulus. Runtime yang dipakai adalah PHP 8.3.37, MySQL 8.0.30, Apache 2.4.54, Node.js 24.18.0, npm 12.0.2 dan Chrome 159.0.8154.108. [Matriks dan perintah](TESTING.md)
- Chrome memeriksa login dan 16 halaman internal pada 1920×1080, 1440×1024, 1366×768, 1280×800, 1242×800, 768×1024 dan 390×844. Matriks mencakup Light dan Dark, dua posisi sidebar pada desktop dan drawer pada tablet serta ponsel. Ada 24 kombinasi tampilan dan 384 kunjungan ke halaman internal. Login dan logout menggunakan akun uji pada server PHP loopback.
- Smoke Apache awal lulus pada 101 permintaan, mencakup aset lokal, redirect login, proteksi berkas privat, host default pada port 80 dan 443, serta penolakan URL `.test`. Vhost memakai `public/`. Permintaan melalui antarmuka LAN mendapat 403.
- Audit keuangan merekonsiliasi 22 metrik dan 44 pemeriksaan tanpa selisih. Audit transaksi, pembayaran, persediaan dan FIFO juga menghasilkan nol selisih.
- Skema operasional berisi 16 tabel InnoDB yang terdiri dari 15 tabel bisnis dan 1 tabel teknis `idempotency_keys`, dengan 130 atribut, 24 foreign key dan 24 CHECK aktif. Satu administrator aktif adalah satu-satunya baris. Checksum data dan definisi seluruh tabel identik sebelum dan sesudah regresi. Seluruh skema uji yang dibuat dibersihkan.
- Verifikasi integritas arsip lama mencakup tiga dump Phase 14.1 dan 2.195 berkas Phase 14.2.
- Sesudah pelepasan toolkit, lint 191 PHP dan 32 JavaScript, build Tailwind, 101 permintaan HTTP, audit operasional dan smoke Chrome lulus. Tampilan Dashboard kosong diperiksa kembali, dan hasil build aset cocok dengan baseline Git.
- Pengguna melakukan restart layanan Laragon. Verifikasi proses Apache dan MySQL baru, 101 permintaan HTTP, migration 001–004 dan checksum database setelah restart lulus.

## Struktur operasional

```text
total-motor-service-2/
├── app/
│   ├── Controllers/  Helpers/  Middleware/  Models/
│   └── Repositories/  Services/  Views/
├── config/
├── database/
│   ├── migrations/
│   └── seeders/
├── docs/
├── frontend/
├── public/
│   ├── assets/
│   └── index.php
├── routes/
├── storage/
│   ├── auth/
│   └── logs/
├── .env  .env.example  .gitignore  .htaccess
├── AGENTS.md  README.md
└── package.json  package-lock.json
```

Git menyimpan histori proyek dan `node_modules/` menyimpan dependensi build yang telah terpasang. Toolkit, 24 tangkapan layar Dashboard dari matriks Chrome, PDF nota, benchmark, log dan dokumen historis tersedia di `%LOCALAPPDATA%\TMS2-Archive\phase14-3-20261224-a4240cb`. Tangkapan layar menggunakan server loopback dan akun uji untuk menjaga data bengkel. Manifest mencakup 880 berkas dengan ukuran total 94.624.559 byte. SHA-256 manifest adalah `f92c95d737527740962ba1d75621ed18ff9f9363f89cecfb1a238c9f72a60184`. Panduan pemulihan tersedia di `workspace/storage/phase14-3/RESTORE.md`.

## Perubahan nota dan status penerimaan

Pengguna menetapkan nama Total Motor Service 2 sebagai satu-satunya identitas bengkel yang ditampilkan pada nota saat ini. `WORKSHOP_ADDRESS` dan `WORKSHOP_WHATSAPP` dikosongkan di `.env` karena nilai resmi menunggu konfirmasi. Field kosong disembunyikan pada header. Suite nota diulang sesudah keputusan ini dan lulus untuk preview, keyboard serta PDF thermal 58 mm. Temuan Critical atau High yang terbuka dalam cakupan lokal berjumlah nol.

| Pemeriksaan penerimaan | Status |
|---|---|
| UAT administrator dan persetujuan pemilik | Belum Diuji |
| Printer thermal 58 mm dan scanner barcode | Belum Diuji |
| Ponsel fisik, input sentuh dan pembaca layar | Belum Diuji |
| WhatsApp Click to Chat nyata dan pengiriman pesan | Belum Diuji |
| Alamat lengkap dan WhatsApp resmi bengkel | Menunggu konfirmasi |
| Restart layanan Laragon | Lulus |
| Penetapan rilis lokal | Disetujui pengguna pada 24 Desember 2026 WIB dengan status UAT, perangkat, alamat dan WhatsApp yang tercatat |
| Checkpoint dan tag lokal | Checkpoint rilis ditandai dengan annotated tag `v1.0.0` |

[Panduan UAT dan perangkat](UAT-PHASE-13-3.md)
