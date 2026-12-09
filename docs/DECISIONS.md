# Register keputusan

## Keputusan bisnis

Rujukan resmi adalah [PRD v1.1 §11](PRD.md). Phase 01 tidak menetapkan perubahan bisnis.

| ID | Keputusan | Status |
|---|---|---|
| D01 | Stok dialokasi saat penggunaan aktual atau penyelesaian sisa, tanpa reservasi. Perubahan item bebas hanya sebelum pembayaran/alokasi. | Disetujui |
| D02 | Refund berdasar kesepakatan dan dapat bertahap, dengan dana ditahan serta HPP barang tidak kembali terpisah. | Disetujui |
| D03 | Retail kredit wajib pelanggan. Retail selesai saat barang diserahkan. | Disetujui |
| D04 | Servis tanpa interval mempertahankan jadwal lama. | Disetujui |
| D05 | Transfer pemilik menonaktifkan jadwal lama dan mempertahankan snapshot transaksi. | Disetujui |
| D06 | Bulan kalender dengan batas akhir bulan, WIB, pembulatan half-up rupiah, dan cutoff historis. | Disetujui |
| D07 | Pembelian stok dibayar langsung, stok awal tanpa kas keluar. Dua atribut tambahan persediaan disetujui. | Disetujui sebagai baseline, praktik bengkel belum diverifikasi |
| D08 | Laba sederhana, biaya operasional/nonpenjualan/pembatalan terpisah, tanpa tutup buku. | Disetujui |
| D09 | Validasi migrasi, constraint, locking, dan histori pada database target. | Terbuka untuk Phase 02 dan pengujian modul terkait |
| D10 | Identitas resmi bengkel, alamat, telepon, dan praktik aktual. | Terbuka, verifikasi sebelum finalisasi nota dan deployment |

## Temuan acuan

| Temuan | Tindak lanjut |
|---|---|
| U05 di PRD §10 masih menyebut keputusan terbuka untuk retail kredit anonim. | Gunakan PRD §5.3 dan D03 yang disetujui. Saat Phase 07 uji retail lunas tanpa pelanggan dan tolak retail belum lunas tanpa pelanggan. Catat perbedaan redaksi untuk revisi dokumen yang disetujui. |
| DBML/ERD Gambar 4.14 dan artefak mockup Figma/Stitch disebut dalam acuan, tetapi filenya tidak tersedia di workspace. | Gunakan baseline tekstual. Cocokkan DBML, nullability dan tipe fisik saat Phase 02. Tinjau mockup jika tersedia saat Phase 03. |
| DESIGN §6 belum menyebut sumber mutasi dan metode pembayaran pada form stok masuk. | Pada Phase 06, gunakan PRD §6.1 sebagai aturan wajib pembelian dan tinjau bagaimana form membedakan pembelian dari stok awal. |
| DESIGN §7 berisi urutan fase Figma, sedangkan PRD §9 merangkum urutan implementasi. | Gunakan [roadmap pengembangan](ROADMAP.md) Phase 00–15 dari instruksi pengguna. |

## Keputusan teknis Phase 01

| ID | Keputusan dan alasan |
|---|---|
| T01 | Gunakan autoload `App\` ke `app/` dan kapitalisasi yang sama dengan folder/kelas untuk mendukung lingkungan case-sensitive. Struktur starter dipakai sebagai dasar. |
| T02 | Konfigurasi umum di `config/app.php`. `APP_ENV` dipilih dari environment proses, lalu `.env` berformat INI, lalu default `production`. Nilai yang diizinkan `local`, `test`, `production`. Error publik tetap generik di seluruh lingkungan. |
| T03 | Log internal berisi waktu WIB, tipe kesalahan, nama file, dan baris. Penulisan memakai lock file dan fallback logger PHP. Pesan mentah, trace, serta data input dikeluarkan dari log untuk menjaga privasi. |
| T04 | Vhost Laragon yang ada memakai `public/`. Aturan Apache di root menutup akses lewat default `localhost` port 80, dan aturan di `public/` mematikan directory listing, SSI dan CGI serta menolak file tersembunyi. Port 443 memakai konfigurasi server utama yang mengabaikan `.htaccess`. Setelah pengguna menyetujui, tambahkan include `total-motor-service-2-access.conf` dengan `Require all denied` khusus direktori proyek. Vhost HTTP yang sudah ada memberi izin eksplisit ke `public/`. Pengaturan TLS lokal tidak diubah. |
| T05 | Inisialisasi Git lokal pada `main`. Rahasia serta artefak runtime diabaikan, dengan contoh environment dan penanda direktori log disertakan. |
| T06 | Pertahankan halaman setup dan CSS diagnostik. Tailwind dan library UI mengikuti phase pemakaiannya. |

Catat setiap perubahan berikutnya beserta alasan, status persetujuan, dan dampaknya pada skema, UI, pengujian serta dokumen KP. Amandemen acuan yang disetujui memerlukan persetujuan pengguna.
