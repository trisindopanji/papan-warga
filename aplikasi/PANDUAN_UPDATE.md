# Panduan pembaruan Papan Warga
Versi target: v0.1.0-alpha.2 (prarilis pengujian). Gunakan hanya ZIP dan checksum dari [GitHub Releases](https://github.com/trisindopanji/papan-warga/releases) setelah tersedia; jangan menggunakan paket kandidat lama. Belum ada layanan hosting resmi. Tidak ada upgrade otomatis yang menimpa instalasi atau remote kill switch.

## Dua jalur
**Hosted opsional:** operator Papan Warga mengelola deployment per RT secara terisolasi, memberi pengumuman waktu pemeliharaan, backup, uji versi baru, lalu mengalihkan layanan. Warga tidak perlu mengunduh server baru. PWA memuat aset baru ketika service worker/browser memperbarui, tanpa menghapus akun.
**Self-host:** administrator membuka menu Pembaruan > Periksa pembaruan. Menu hanya meminta daftar rilis resmi GitHub pada saat diklik (tanpa token atau data warga), menampilkan versi terpasang dan versi yang lebih baru. Default kanal stabil; versi alpha/beta/rc harus dipilih secara eksplisit. Jika jaringan gagal, aplikasi tidak mengklaim versi terbaru. Unduh hanya paket resmi setelah membaca changelog.

## Rencana rilis
- Setiap perubahan yang siap dirilis mendapat tag versi unik, contoh v0.1.0-alpha.1 kemudian v0.1.0-alpha.2. Versi konfigurasi aplikasi harus sama dengan tag.
- GitHub Release memuat catatan perubahan, batas pengujian, kompatibilitas/migrasi, file ZIP sumber resmi, SHA-256, dan langkah rollback. Jangan menggunakan ZIP dari pihak lain.
- Lakukan CI dan clean install; buat uji upgrade dari versi sebelumnya menggunakan data fiktif. Untuk produksi, verifikasi MySQL/MariaDB, concurrency, backup, hak akses dan lampiran sebelum rilis.
- Menu update tidak mengirim data pribadi dan tidak memaksa pemasangan. Aplikasi inti dan pembaruan resmi gratis sesuai lisensi.

## Staging otomatis lokal (tersedia mulai alpha.2)
Perintah ini menjalankan rangkaian pemulihan, migrasi dan pemeriksaan dalam **salinan baru**, bukan memasang versi otomatis. Diuji dengan backup dari schema alpha.1 dan data fiktif.

1. Ikuti langkah 1–3 di bagian manual di bawah: hentikan semua penulis data untuk backup final, verifikasi backup dan SHA-256 rilis resmi, ekstrak versi baru ke direktori terpisah. Gunakan folder privat terenkripsi dengan ruang cukup untuk backup, salinan, dan snapshot pascamigrasi; jangan gunakan folder public/web.
2. Di folder aplikasi versi baru, jalankan composer install --no-interaction --prefer-dist. Siapkan .env lokal dari .env.example, pertahankan APP_KEY lama dari sumber privat, dan gunakan SQLite. Jangan menjalankan composer setup, papan:install atau key:generate terhadap data lama. Konfigurasi tidak boleh di-cache; ekstensi PHP/Composer harus memenuhi syarat, termasuk BCMath atau GMP.
3. Dari aplikasi versi baru, jalankan:

~~~sh
php artisan papan:upgrade-stage "/path/backup-awal" "/path/staging-baru"
~~~

Contoh Windows: gunakan folder di luar kedua instalasi, dengan induk yang sudah ada, misalnya D:/PapanWargaPrivat/backup-awal dan D:/PapanWargaPrivat/staging-baru. Folder staging harus belum ada. Perintah tidak mengubah .env, database aktif, konfigurasi webserver, atau backup awal.
4. Jika berhasil, folder staging berisi database.sqlite dan receipts (salinan uji yang telah dimigrasikan), runtime terpisah, source-manifest.json (riwayat manifest sebelum migrasi; **bukan manifest backup yang berlaku untuk salinan baru**), verified-after (snapshot utuh baru dengan manifest sendiri), serta UPGRADE_READY.json. Marker baru dibuat setelah migrasi, doctor, integritas dan verifikasi bukti lulus; tidak berarti aplikasi sudah dialihkan atau siap produksi. Periksa kembali snapshot:

~~~sh
php artisan papan:verify-backup "/path/staging-baru/verified-after"
~~~

5. Jika gagal, **jangan alihkan layanan**. Periksa log privat bila tersedia; perbaiki masalah dan gunakan folder staging baru. Backup awal tidak ditimpa; jangan menggunakan folder tanpa UPGRADE_READY.json.
6. Untuk uji fungsional terpisah, siapkan .env versi baru secara privat yang menunjuk DB_DATABASE ke database.sqlite dalam folder staging dan DUES_RECEIPTS_ROOT ke receipts staging (jangan tunjuk ke verified-after, itu snapshot). Set DB_URL kosong, APP_ENV=local, APP_DEBUG=false, PAPAN_PUSH_ENABLED=false dan nonaktifkan worker serta layanan eksternal. Pertahankan APP_KEY lama secara privat. Jalankan server loopback dengan port berbeda, periksa login, daftar rumah/KK, iuran, kas, bukti privat, hak akses, PWA dan modul baru. Jangan memanggil worker push. Data yang diubah saat latihan tidak boleh dianggap backup final.
7. Pengalihan masih manual dan tidak termasuk perintah ini. Jika uji dilakukan dengan backup lama, ulangi backup final setelah semua proses penulis data berhenti lalu buat staging baru. Ikuti prosedur pengalihan/rollback manual di bawah; jangan mengganti database lama atau mengembalikan snapshot tanpa rekonsiliasi setelah transaksi baru.


## Pembaruan bertahap untuk self-host SQLite (lokal pengembangan/manual)
1. Baca changelog. Pastikan PHP dan ekstensi memenuhi persyaratan. Hentikan proses yang dapat menulis data selama backup final (web, worker, dan antrean push); jangan melakukan pembaruan saat transaksi aktif. Untuk pilot nyata nanti tetapkan jadwal pemeliharaan.
2. Di folder aplikasi lama, buat snapshot terpadu dengan php artisan papan:backup <folder-backup-baru-di-luar-aplikasi>, lalu php artisan papan:verify-backup <folder-backup>. Simpan secara privat. Backup memuat data dan bukti pembayaran, bukan file .env atau kunci. Simpan .env/APP_KEY, kunci SSE/VAPID dan konfigurasi server secara terpisah di media privat/terenkripsi. Jangan mengirimkannya ke GitHub atau grup chat.
3. Cocokkan SHA-256 paket dengan yang diumumkan pada GitHub Release. Windows: Get-FileHash -Algorithm SHA256 <nama-zip>. Linux: sha256sum <nama-zip>. Bila hash berbeda, jangan ekstrak/eksekusi paket. Ekstrak ke direktori baru, bukan mengganti file secara langsung.
4. Pulihkan backup ke direktori salinan baru menggunakan php artisan papan:restore-test <folder-backup> <folder-salinan-baru> dari versi lama. Ini membuat database.sqlite dan folder receipts terverifikasi. Jangan gunakan restore pada database aktif.
5. Di aplikasi versi baru, jalankan composer install --no-interaction --prefer-dist. Jangan jalankan composer setup atau papan:install pada data lama. Buat konfigurasi lokal dari .env.example, pertahankan APP_KEY lama (jangan generate ulang) dan set DB_CONNECTION=sqlite, DB_DATABASE ke database **salinan**, DUES_RECEIPTS_ROOT ke folder receipts **salinan**. Pastikan DB_URL tidak menunjuk database aktif, APP_ENV=local, APP_DEBUG=false, serta push OFF. Kunci dan konfigurasi layanan lain dipindahkan secara privat jika diperlukan, bukan lewat paket rilis.
6. Sebelum migrasi, periksa jalur database dan storage salinan benar. Jalankan php artisan migrate --no-interaction dan php artisan papan:doctor --require-installed. Uji versi baru di loopback port berbeda agar tidak bertabrakan; uji masuk pengurus/warga, daftar rumah/KK, kas, tagihan, bukti privat, hak akses, dan PWA. Tidak perlu membuat akun baru atau menginput ulang data.
7. Jika gagal, hentikan versi baru; instalasi lama masih utuh. Jika berhasil, hanya setelah backup final/data tidak berubah, alihkan konfigurasi layanan ke versi baru dan aktifkan kembali pekerja yang sudah diverifikasi. Bila terjadi perubahan data selama uji, ulangi backup final dan migrasi salinan sebelum pengalihan. Backup lama jangan dihapus.
8. Rollback aman sebelum ada transaksi di versi baru: arahkan kembali ke versi lama. Setelah ada data baru, jangan sekadar mengganti database ke backup lama; hentikan perubahan, periksa migrasi dan rekonsiliasi data. Rencana rollback produksi perlu diuji tersendiri.

## Batas
Menu cek rilis dan verifikasi lokal telah dikembangkan; belum ada auto-updater yang menjalankan ZIP dari browser. Alur pemulihan salinan dan latihan migrasi SQLite alpha.1 ke alpha.2 sudah tersedia; uji migrasi lintas versi produksi belum selesai. Jangan memakai prosedur lokal untuk database produksi, shared hosting atau MySQL/MariaDB sebelum petunjuk dan uji yang sesuai tersedia.
