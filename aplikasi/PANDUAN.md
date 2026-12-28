# Panduan Papan Warga
Versi v0.1.0-alpha.2 - prarilis pengujian. Satu instalasi per RT. Hanya untuk pengujian dengan data fiktif. Jangan menggunakan untuk layanan darurat, transaksi sungguhan, atau data warga nyata sebelum pilot dan pemeriksaan keamanan.

## Bantuan tetangga (simulasi)

Tujuan utama Papan Warga adalah menguatkan gotong royong: warga terverifikasi dalam RT yang sama dapat mengetahui tetangga yang membutuhkan bantuan, menghubungi pengurus, dan memantau respons. Modul ini masih terkunci pada lingkungan lokal/testing. **Jangan menggunakan simulasi ini saat darurat nyata.**

### Ajukan laporan
1. Masuk sebagai warga terverifikasi, pilih **Minta bantuan**, lalu baca peringatan latihan.
2. Cek **Rumah terdaftar**. Pilih **Saya berada di rumah terdaftar** hanya jika benar; ini dapat menjadi lokasi cadangan jika GPS tidak tersedia. Jika kejadian di tempat lain, isi **Nomor rumah kejadian** bila diketahui. Nomor yang berbeda dari rumah terdaftar pelapor ditandai belum terverifikasi. Nomor rumah terdaftar adalah identitas sumber, bukan bukti pelapor sedang berada di sana.
3. Pilih **Gunakan lokasi perangkat (GPS)** untuk mengambil titik atas izin browser. GPS hanya diambil saat tombol ditekan; koordinat dapat dihapus sebelum mengirim. Titik perangkat menyertakan perkiraan akurasi dan waktu pengambilan, bukan pelacakan langsung atau verifikasi independen. Data lokasi yang tidak lengkap atau kedaluwarsa ditolak. Jika GPS tidak tersedia, isi patokan atau nomor rumah kejadian. Jangan tulis nama, nomor telepon, NIK, atau informasi pribadi pada kolom patokan yang akan dibagikan.
4. Pilih jenis bantuan dan isi keterangan tambahan jika diperlukan. Jenis bantuan, keterangan pribadi, dan nama hanya terlihat oleh pelapor serta pengurus berwenang, bukan di papan bersama RT.
5. Centang konfirmasi bahwa ini latihan dan setuju berbagi nomor rumah, patokan, serta GPS yang tersedia kepada warga terverifikasi satu RT selama laporan aktif. Pilih **Kirim simulasi bantuan**. Persetujuan diperlukan pada form ini; satu warga hanya dapat memiliki satu laporan aktif.

### Pantau dan bantu dengan aman
- Buka **Pantau bantuan RT**. Warga terverifikasi satu RT menerima pemberitahuan dalam aplikasi saat halaman terbuka dan dapat melihat status seluruh laporan aktif. Tidak perlu melihat detail pribadi pelapor atau mengubah status sendiri.
- Jika pelapor menyetujui, nomor rumah terdaftar/dilaporkan, patokan, dan GPS hanya tampil pada laporan aktif. Nomor rumah dicatat saat laporan dibuat. Apabila tersedia, titik GPS menampilkan koordinat, akurasi, waktu pengambilan, dan tombol **Buka titik di Google Maps**. Membuka tombol secara sukarela membawa titik ke layanan peta eksternal; tidak ada peta yang dibuka otomatis. Jika GPS tidak tersedia, konfirmasikan patokan dengan pengurus.
- Hanya administrator/ketua RT yang berwenang mengubah status: **Belum ditanggapi → Diterima pengurus → Menuju lokasi → Sudah sampai → Selesai**. Laporan yang masih menunggu dapat dibatalkan pengurus; jika pengajuan keliru, pelapor menghubungi pengurus.
- Lokasi disembunyikan dari papan bersama setelah laporan selesai atau dibatalkan. Papan masih dapat menampilkan status umum hingga 20 laporan selesai/dibatalkan dalam 24 jam terakhir. Laporan lama tidak otomatis membagikan lokasi. Ini bukan penghapusan catatan riwayat internal pelapor/pengurus.
- SSE lokal dan polling cadangan memperbarui halaman yang sedang terbuka. Web Push masih default OFF dan opt-in; payload hanya kabar generik, bukan nama/alamat/koordinat. Jika koneksi putus atau halaman ditutup, pemberitahuan tidak dijamin. Lihat [PANDUAN_PUSH_LATIHAN.md](PANDUAN_PUSH_LATIHAN.md).
- Selalu utamakan keselamatan. Jangan sebarkan tangkapan layar lokasi, mendatangi ancaman seorang diri, berkerumun, mengejar orang, atau main hakim sendiri. Koordinasikan bantuan dengan pengurus dan hubungi petugas keamanan/layanan darurat setempat bila diperlukan. Pemberitahuan tidak berarti petugas telah menerima atau menanggapi.

Uji simulasi lokal dengan tiga sesi fiktif menunjukkan perubahan status SSE 0,695–0,908 detik, serta lokasi tidak tampil di papan bersama setelah selesai. Ini bukan hasil uji GPS HP fisik, Web Push nyata, layar terkunci, jaringan seluler, hosting produksi, atau pilot.

## Memasang dan menjalankan
Syarat: PHP 8.3+, Composer 2, ekstensi PDO SQLite, mbstring, OpenSSL, cURL, fileinfo, dan BCMath atau GMP. Installer memeriksa prasyarat sebelum membuat database; ekstensi BCMath/GMP diperlukan agar kesiapan Web Push dapat diperiksa dengan aman. Antarmuka memakai aset statis; Node.js diperlukan hanya untuk tes JavaScript atau SSE lokal opsional.

1. Unduh sumber dari rilis GitHub resmi dan periksa checksum. Ekstrak ke folder baru. Gunakan paket alpha.2 dari [GitHub Releases](https://github.com/trisindopanji/papan-warga/releases) setelah tersedia; rilis alpha.1 belum mencakup papan bantuan tetangga alpha.2.
2. Buka terminal di folder aplikasi. Jalankan composer setup. Installer menyiapkan database baru dan APP_KEY, menolak .env atau database yang sudah ada, serta menjalankan pemeriksaan kesehatan.
3. Jalankan php artisan papan:install. Isi nama RT, administrator, email, sandi minimal 12 karakter dan konfirmasi. Tidak ada akun bawaan.
4. Jalankan php artisan serve --host=127.0.0.1 --port=8000. Buka /login untuk pengurus, /masuk-warga untuk warga.
5. Hentikan server dengan Ctrl+C. Jangan mengekspos development server ke jaringan publik.

Jika Composer berhenti karena waktu proses 300 detik, pastikan belum ada .env atau database.sqlite. Untuk pemasangan baru saja, naikkan batas waktu di terminal yang sama menjadi 1200 detik: PowerShell: `$env:COMPOSER_PROCESS_TIMEOUT = "1200"`; Linux/macOS: `COMPOSER_PROCESS_TIMEOUT=1200 composer setup`. Di PowerShell jalankan composer setup setelah pengaturan itu. Jika .env atau database sudah terbentuk, jangan mencoba ulang atau menghapusnya; cek panduan dan gunakan folder baru untuk latihan instalasi. Jangan menjalankan composer update sebagai pengganti composer install.

Jika OpenSSL tidak dapat menghasilkan kunci pada Windows, pastikan OPENSSL_CONF menunjuk ke konfigurasi OpenSSL pada distribusi PHP yang aktif. Gunakan pengaturan khusus terminal, bukan perubahan global yang mengganggu aplikasi lain.

## Pengurus
Administrator mengelola pengurus, identitas RT/RW, rumah dan keluarga, pengumuman, agenda, aduan, iuran dan buku kas latihan. Ketua menangani informasi/aduan/respons bantuan, sekretaris administrasi rumah dan verifikasi warga, bendahara simulasi keuangan. Semua izin diperiksa server-side.
- Buat pengurus melalui dashboard Kelola akun pengurus; kode sekali pakai diberikan langsung kepada pengurus terverifikasi, berlaku 15 menit. Pengurus membuka Pemulihan pengurus untuk menentukan sandinya. Admin dapat mengubah jabatan, menonaktifkan, mengaktifkan kembali atau memulihkan akun, dengan konfirmasi dan sandi administrator. Sesi sebelumnya dicabut.
- Administrator utama dipulihkan hanya oleh operator server berwenang melalui php artisan papan:pulihkan-admin, setelah verifikasi identitas. Jangan berbagi kata sandi atau kode.

## Warga dan administrasi
Warga mendaftar dengan nomor HP, kata sandi dan konfirmasi. Pengurus memverifikasi identitas secara langsung; tidak ada OTP berbayar. Akun disetujui baru dapat login. Jika kehilangan akses, administrator memverifikasi identitas dan menerbitkan kode pemulihan sekali pakai. 
Tambah rumah dengan kode internal unik, lalu keluarga dan anggota. Satu rumah dapat memiliki beberapa KK. Jangan memasukkan NIK/nomor KK resmi atau data pribadi pada demo. Impor rumah terlebih dahulu; impor keluarga/anggota CSV memakai template, preview dan konfirmasi, maksimal 500 baris, tidak menimpa data lama. Tautkan akun warga ke identitas kepala/anggota yang diverifikasi. Warga hanya melihat kode rumah/keluarganya sendiri pada administrasi; pengecualian terbatas adalah nomor rumah yang disetujui pelapor pada papan bantuan aktif.

## Informasi dan kegiatan
Pengumuman/agenda dibuat sebagai draf sebelum publikasi; dapat ditarik atau dibatalkan sesuai alur. Warga melihat yang terbit. Aduan non-darurat bersifat privat, dengan tanggapan dua arah dan riwayat.

## Iuran dan kas (simulasi)
Buat tagihan per rumah, manual atau massal. Warga terverifikasi yang tertaut rumah aktif dapat melihat tagihannya dan memasukkan pembayaran fiktif, termasuk sebagian. Bukti privat JPG/PNG/PDF maksimum 5 MB hanya untuk pembayaran pending, bukan URL publik. Bendahara memverifikasi penerimaan; setelah itu entri kas tercatat. Pembalik transaksi memiliki alasan/riwayat, tidak menghapus bukti lama. Tidak ada integrasi pembayaran nyata. Persetujuan kas dan penutupan buku tersedia pada calon alpha.2 lokal (lihat tambahan di bawah); kebijakan keuangan pilot masih perlu.

## CCTV (simulasi)
Menu CCTV adalah inventaris/izin simulasi area bersama. Admin memberi izin per kamera dan akun terverifikasi dengan masa berlaku, serta dapat mencabut izin. Tidak ada live stream, NVR, rekaman atau alarm fisik.

## Instal di HP
Tombol Instal Papan Warga tampil pada browser yang mendukung PWA. Jika tidak tersedia, gunakan menu browser Add to Home Screen/Pasang aplikasi. HTTPS diperlukan pada perangkat fisik. PWA tidak menyimpan data privat untuk penggunaan offline; koneksi dibutuhkan untuk perubahan dan bantuan.

## Backup dan pembaruan
- php artisan papan:backup <folder-baru-di-luar-aplikasi> membuat backup SQLite + bukti, manifest/hash terverifikasi.
- php artisan papan:verify-backup <folder-backup> memverifikasi.
- php artisan papan:restore-test <folder-backup> <folder-baru> hanya membuat salinan pemulihan, tidak menimpa data aktif.
Backup berisi data sensitif; simpan privat dan terenkripsi. Simpan .env/APP_KEY dan kunci layanan secara terpisah. Mulai alpha.2, operator dapat menjalankan php artisan papan:upgrade-stage <folder-backup> <folder-staging-baru> dari versi baru untuk memigrasi salinan, doctor dan verifikasi pascamigrasi. Tidak mengalihkan layanan. Lihat PANDUAN_UPDATE.md untuk pembaruan versi, backup, staging dan rollback. Jangan jalankan migrate:fresh pada database yang hendak dipertahankan.

## Gratis dan dukungan
Aplikasi inti serta pembaruan tetap gratis menurut LICENSE. Iuran RT dan jasa hosting opsional berbeda dari biaya aplikasi. Panduan pelaporan pungutan ada di PELAPORAN_PUNGUTAN.md pada root repository. Laporkan masalah dengan data fiktif; masalah keamanan melalui jalur privat pada SECURITY.md.

## Pengujian
php artisan test --compact, node --test tests/js/*.test.cjs, composer audit --locked. Kandidat lokal terbaru: 102 tes Laravel / 1.854 assertions, 15 tes JS, 28 migrasi uji. Hasil tes lokal tidak menyatakan siap produksi. Pengujian server HTTPS, data nyata, GPS/push HP fisik, layar terkunci, kemampuan kamera dan pilot warga dilakukan terpisah.

## Tambahan calon alpha.2 (belum tersedia pada rilis alpha.1)
Admin dapat mengaktifkan persetujuan transaksi manual pada menu Persetujuan kas; pastikan ada peninjau berbeda. Bendahara mengajukan transaksi, admin/ketua menyetujui atau menolak. Iuran tetap diverifikasi sesuai alur sebelumnya; koreksi pembalik diaudit terpisah. Tutup bulan yang lalu secara berurutan dan selesaikan pengajuan/pembayaran pending. Periode tertutup tidak menerima catatan mundur. Ringkasan agregat warga diterbitkan terpisah dan tidak memuat nama/rincian.
Menu Lampiran pada kartu pengumuman/agenda menyimpan satu file aktif per draf, versi lama dicabut sebelum pengganti. Warga hanya memperoleh lampiran pengumuman terbit atau agenda aktif. File JPG/PNG/PDF maksimal 1 MB, tidak boleh mengandung data pribadi; pengunduhan privat, bukan preview inline. Logo lingkungan dapat disetel admin melalui Identitas RT/RW, PNG/JPG max 512 KB dan 32-1024 px. Logo resmi Papan Warga tetap ada. File tersimpan di SQLite dan ikut backup, jangan pakai file nyata sebelum kebijakan/pemindaian keamanan memadai.
