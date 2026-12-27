# Panduan pembaruan Papan Warga
Versi awal calon rilis: 0.1.0-alpha.1. Belum ada layanan hosting resmi atau rilis publik. Tidak ada upgrade otomatis yang menimpa instalasi atau remote kill switch.

## Dua jalur
**Hosted opsional:** operator Papan Warga mengelola deployment per RT secara terisolasi, memberi pengumuman waktu pemeliharaan, backup, uji versi baru, lalu mengalihkan layanan. Warga tidak perlu mengunduh server baru. PWA memuat aset baru ketika service worker/browser memperbarui, tanpa menghapus akun.
**Self-host:** administrator membuka menu Pembaruan > Periksa pembaruan. Menu hanya meminta daftar rilis resmi GitHub pada saat diklik (tanpa token atau data warga), menampilkan versi terpasang dan versi yang lebih baru. Default kanal stabil; versi alpha/beta/rc harus dipilih secara eksplisit. Jika jaringan gagal, aplikasi tidak mengklaim versi terbaru. Unduh hanya paket resmi setelah membaca changelog.

## Rencana rilis
- Setiap perubahan yang siap dirilis mendapat tag versi unik, contoh v0.1.0-alpha.1 kemudian v0.1.0-alpha.2. Versi konfigurasi aplikasi harus sama dengan tag.
- GitHub Release memuat catatan perubahan, batas pengujian, kompatibilitas/migrasi, file ZIP sumber resmi, SHA-256, dan langkah rollback. Jangan menggunakan ZIP dari pihak lain.
- Lakukan CI dan clean install; buat uji upgrade dari versi sebelumnya menggunakan data fiktif. Untuk produksi, verifikasi MySQL/MariaDB, concurrency, backup, hak akses dan lampiran sebelum rilis.
- Menu update tidak mengirim data pribadi dan tidak memaksa pemasangan. Aplikasi inti dan pembaruan resmi gratis sesuai lisensi.

## Pembaruan bertahap untuk self-host SQLite (lokal pengembangan)
1. Baca changelog. Pastikan PHP dan ekstensi memenuhi persyaratan. Hentikan proses yang dapat menulis data selama backup final (web, worker, dan antrean push); jangan melakukan pembaruan saat transaksi aktif. Untuk pilot nyata nanti tetapkan jadwal pemeliharaan.
2. Di folder aplikasi lama, buat snapshot terpadu dengan php artisan papan:backup <folder-backup-baru-di-luar-aplikasi>, lalu php artisan papan:verify-backup <folder-backup>. Simpan secara privat. Backup memuat data dan bukti pembayaran, bukan file .env atau kunci. Simpan .env/APP_KEY, kunci SSE/VAPID dan konfigurasi server secara terpisah di media privat/terenkripsi. Jangan mengirimkannya ke GitHub atau grup chat.
3. Cocokkan SHA-256 paket dengan yang diumumkan pada GitHub Release. Windows: Get-FileHash -Algorithm SHA256 <nama-zip>. Linux: sha256sum <nama-zip>. Bila hash berbeda, jangan ekstrak/eksekusi paket. Ekstrak ke direktori baru, bukan mengganti file secara langsung.
4. Pulihkan backup ke direktori salinan baru menggunakan php artisan papan:restore-test <folder-backup> <folder-salinan-baru> dari versi lama. Ini membuat database.sqlite dan folder receipts terverifikasi. Jangan gunakan restore pada database aktif.
5. Di aplikasi versi baru, jalankan composer install --no-interaction --prefer-dist. Jangan jalankan composer setup atau papan:install pada data lama. Buat konfigurasi lokal dari .env.example, pertahankan APP_KEY lama (jangan generate ulang) dan set DB_CONNECTION=sqlite, DB_DATABASE ke database **salinan**, DUES_RECEIPTS_ROOT ke folder receipts **salinan**. Pastikan DB_URL tidak menunjuk database aktif, APP_ENV=local, APP_DEBUG=false, serta push OFF. Kunci dan konfigurasi layanan lain dipindahkan secara privat jika diperlukan, bukan lewat paket rilis.
6. Sebelum migrasi, periksa jalur database dan storage salinan benar. Jalankan php artisan migrate --no-interaction dan php artisan papan:doctor --require-installed. Uji versi baru di loopback port berbeda agar tidak bertabrakan; uji masuk pengurus/warga, daftar rumah/KK, kas, tagihan, bukti privat, hak akses, dan PWA. Tidak perlu membuat akun baru atau menginput ulang data.
7. Jika gagal, hentikan versi baru; instalasi lama masih utuh. Jika berhasil, hanya setelah backup final/data tidak berubah, alihkan konfigurasi layanan ke versi baru dan aktifkan kembali pekerja yang sudah diverifikasi. Bila terjadi perubahan data selama uji, ulangi backup final dan migrasi salinan sebelum pengalihan. Backup lama jangan dihapus.
8. Rollback aman sebelum ada transaksi di versi baru: arahkan kembali ke versi lama. Setelah ada data baru, jangan sekadar mengganti database ke backup lama; hentikan perubahan, periksa migrasi dan rekonsiliasi data. Rencana rollback produksi perlu diuji tersendiri.

## Batas
Menu cek rilis dan verifikasi lokal telah dikembangkan; belum ada auto-updater yang menjalankan ZIP dari browser. Alur pemulihan salinan sudah tersedia; uji migrasi lintas versi produksi belum selesai. Jangan memakai prosedur lokal untuk database produksi, shared hosting atau MySQL/MariaDB sebelum petunjuk dan uji yang sesuai tersedia.
