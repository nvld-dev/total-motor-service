# Progres proyek

**Pembaruan:** 9 Desember 2026 (WIB)

| Phase | Status aktual |
|---|---|
| 00 — Finalisasi PRD | Baseline PRD v1.1 disetujui. D09 (validasi database) dan D10 (identitas/praktik bengkel) tercatat terbuka. |
| 01 — Project Setup | Selesai untuk lingkungan lokal dan siap ditinjau. Fondasi dan dokumentasi tersedia, pemeriksaan lokal lulus, dan akses langsung melalui HTTP port 80/443 diblokir. TLS lokal belum dikonfigurasi. |
| 02–15 | Belum dimulai. Phase 02 menunggu instruksi berikutnya. |

## Audit awal

- Workspace berisi 21 file starter, termasuk PRD, DESIGN, halaman setup dengan CSS, empat file PHP, serta penanda folder kosong. Struktur modular starter dipertahankan.
- README starter masih mengacu pada XAMPP. PHP 8.3.37 NTS tersedia di Laragon dan PATH PowerShell mengarah ke PHP 8.1.10. Baseline Git belum tersedia.
- Apache sudah memiliki vhost `total-motor-service-2.test` dengan DocumentRoot `public/`. Default `localhost` bisa menyajikan `docs/PRD.md` lewat path proyek pada port 80 sebelum perbaikan. Pemeriksaan port tambahan menemukan HTTP biasa pada port 443 juga menyajikan dokumen tersebut.
- Workspace memuat spesifikasi data di PRD. File DBML/ERD terpisah belum tersedia. Lampiran mockup yang dirujuk DESIGN juga belum tersedia di workspace.

## Perubahan Phase 01

- Tambah `AGENTS.md`, contoh environment, autoload, dan handler error/log. Lengkapi konfigurasi tetap dan bootstrap. Gunakan halaman setup yang sudah tersedia untuk smoke test.
- Tambah aturan `.htaccess` di root dan `public/`, sesuaikan `.gitignore`, serta inisialisasi Git lokal pada `main`. Belum ada remote, commit, atau push.
- Perbarui README untuk Laragon, penyiapan vhost, dan perlindungan default `localhost`. Aturan dalam workspace menutup jalur port 80. Dengan persetujuan pengguna, tambahkan `C:\laragon\etc\apache2\sites-enabled\total-motor-service-2-access.conf` untuk menutup akses proyek pada konfigurasi server utama yang menerima HTTP di port 443. Pemeriksaan konfigurasi, graceful restart, dan smoke test proyek lain lulus.
- Tambah dokumentasi baseline database, roadmap, progres, testing, dan keputusan. PRD dan DESIGN utuh berdasarkan pemeriksaan SHA-256.
- Jalankan versi PHP, environment test, lint semua PHP, cek struktur, proteksi HTTP, dan uji error/log dengan data dummy. Hasil ada di [TESTING](TESTING.md).

Folder migrasi/seeder masih berisi penanda. Penerapan skema MySQL, autentikasi, design system, dan fitur bisnis mengikuti [roadmap](ROADMAP.md). Catatan D09, D10, dan perbedaan acuan ada di [DECISIONS](DECISIONS.md).
