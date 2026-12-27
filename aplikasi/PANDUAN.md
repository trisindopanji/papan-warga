# Panduan Papan Warga
Versi v0.1.0-alpha.1 — prarilis, hanya untuk pengujian dengan data fiktif. Satu instalasi per RT. Jangan menggunakan untuk layanan darurat, transaksi sungguhan, atau data warga nyata sebelum pilot dan pemeriksaan keamanan.

## Memasang dan menjalankan
Syarat: PHP 8.3+, Composer 2, ekstensi PDO SQLite, mbstring, OpenSSL, cURL, fileinfo. Antarmuka memakai aset statis; Node.js diperlukan hanya untuk tes JavaScript atau SSE lokal opsional.

1. Unduh sumber dari rilis GitHub resmi dan periksa checksum. Ekstrak ke folder baru.
2. Buka terminal di folder aplikasi. Jalankan composer setup. Installer menyiapkan database baru dan APP_KEY, menolak .env atau database yang sudah ada, serta menjalankan pemeriksaan kesehatan.
3. Jalankan php artisan papan:install. Isi nama RT, administrator, email, sandi minimal 12 karakter dan konfirmasi. Tidak ada akun bawaan.
4. Jalankan php artisan serve --host=127.0.0.1 --port=8000. Buka /login untuk pengurus, /masuk-warga untuk warga.
5. Hentikan server dengan Ctrl+C. Jangan mengekspos development server ke jaringan publik.

Jika OpenSSL tidak dapat menghasilkan kunci pada Windows, pastikan OPENSSL_CONF menunjuk ke konfigurasi OpenSSL pada distribusi PHP yang aktif. Gunakan pengaturan khusus terminal, bukan perubahan global yang mengganggu aplikasi lain.

## Pengurus
Administrator mengelola pengurus, identitas RT/RW, rumah dan keluarga, pengumuman, agenda, aduan, iuran dan buku kas latihan. Ketua menangani informasi/aduan/respons bantuan, sekretaris administrasi rumah dan verifikasi warga, bendahara simulasi keuangan. Semua izin diperiksa server-side.
- Buat pengurus melalui dashboard Kelola akun pengurus; kode sekali pakai diberikan langsung kepada pengurus terverifikasi, berlaku 15 menit. Pengurus membuka Pemulihan pengurus untuk menentukan sandinya. Admin dapat mengubah jabatan, menonaktifkan, mengaktifkan kembali atau memulihkan akun, dengan konfirmasi dan sandi administrator. Sesi sebelumnya dicabut.
- Administrator utama dipulihkan hanya oleh operator server berwenang melalui php artisan papan:pulihkan-admin, setelah verifikasi identitas. Jangan berbagi kata sandi atau kode.

## Warga dan administrasi
Warga mendaftar dengan nomor HP, kata sandi dan konfirmasi. Pengurus memverifikasi identitas secara langsung; tidak ada OTP berbayar. Akun disetujui baru dapat login. Jika kehilangan akses, administrator memverifikasi identitas dan menerbitkan kode pemulihan sekali pakai. 
Tambah rumah dengan kode internal unik, lalu keluarga dan anggota. Satu rumah dapat memiliki beberapa KK. Jangan memasukkan NIK/nomor KK resmi atau data pribadi pada demo. Impor rumah terlebih dahulu; impor keluarga/anggota CSV memakai template, preview dan konfirmasi, maksimal 500 baris, tidak menimpa data lama. Tautkan akun warga ke identitas kepala/anggota yang diverifikasi. Warga hanya melihat kode rumah/keluarganya sendiri.

## Informasi dan kegiatan
Pengumuman/agenda dibuat sebagai draf sebelum publikasi; dapat ditarik atau dibatalkan sesuai alur. Warga melihat yang terbit. Aduan non-darurat bersifat privat, dengan tanggapan dua arah dan riwayat.

## Iuran dan kas (simulasi)
Buat tagihan per rumah, manual atau massal. Warga terverifikasi yang tertaut rumah aktif dapat melihat tagihannya dan memasukkan pembayaran fiktif, termasuk sebagian. Bukti privat JPG/PNG/PDF maksimum 5 MB hanya untuk pembayaran pending, bukan URL publik. Bendahara memverifikasi penerimaan; setelah itu entri kas tercatat. Pembalik transaksi memiliki alasan/riwayat, tidak menghapus bukti lama. Tidak ada integrasi pembayaran nyata. Penutupan buku, persetujuan dan kebijakan keuangan pilot masih perlu.

## Bantuan dan CCTV (simulasi)
Warga memilih Minta bantuan, izin lokasi perangkat atau patokan manual, dan konfirmasi latihan. Pengurus dapat mencatat diterima, menuju lokasi, sampai, selesai. SSE lokal dan polling menyediakan pembaruan saat aplikasi terbuka. Web Push default OFF; lihat PANDUAN_PUSH_LATIHAN.md. Belum diuji di HP fisik, provider nyata atau layar terkunci.
Menu CCTV adalah inventaris/izin simulasi area bersama. Admin memberi izin per kamera dan akun terverifikasi dengan masa berlaku, serta dapat mencabut izin. Tidak ada live stream, NVR, rekaman atau alarm fisik.

## Instal di HP
Tombol Instal Papan Warga tampil pada browser yang mendukung PWA. Jika tidak tersedia, gunakan menu browser Add to Home Screen/Pasang aplikasi. HTTPS diperlukan pada perangkat fisik. PWA tidak menyimpan data privat untuk penggunaan offline; koneksi dibutuhkan untuk perubahan dan bantuan.

## Backup dan pembaruan
- php artisan papan:backup <folder-baru-di-luar-aplikasi> membuat backup SQLite + bukti, manifest/hash terverifikasi.
- php artisan papan:verify-backup <folder-backup> memverifikasi.
- php artisan papan:restore-test <folder-backup> <folder-baru> hanya membuat salinan pemulihan, tidak menimpa data aktif.
Backup berisi data sensitif; simpan privat dan terenkripsi. Simpan .env/APP_KEY dan kunci layanan secara terpisah. Lihat PANDUAN_UPDATE.md untuk pembaruan versi, backup, staging dan rollback. Jangan jalankan migrate:fresh pada database yang hendak dipertahankan.

## Gratis dan dukungan
Aplikasi inti serta pembaruan tetap gratis menurut LICENSE. Iuran RT dan jasa hosting opsional berbeda dari biaya aplikasi. Panduan pelaporan pungutan ada di PELAPORAN_PUNGUTAN.md pada root repository. Laporkan masalah dengan data fiktif; masalah keamanan melalui jalur privat pada SECURITY.md.

## Pengujian
php artisan test --compact, node --test tests/js/*.test.cjs, composer audit --locked. Hasil tes lokal tidak menyatakan siap produksi. Pengujian server HTTPS, data nyata, kemampuan kamera dan pilot warga dilakukan terpisah.
