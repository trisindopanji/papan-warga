# Web Push (latihan lokal)
Default OFF, khusus APP_ENV local/testing. Ini saluran tambahan untuk [simulasi bantuan tetangga](PANDUAN.md#bantuan-tetangga-simulasi), bukan layanan darurat nyata. Opt-in dilakukan setiap pengguna. Subscription terenkripsi; payload generik tanpa nama/alamat/koordinat. Lokasi hanya dilihat di halaman RT sesuai izin dan persetujuan pelapor selama laporan aktif, bukan pada pesan push. Sesi/izin dan langganan diperiksa ulang saat pengiriman. Layanan push menerima pesan bukan berarti petugas menerima/menanggapi.

1. Siapkan origin HTTPS untuk perangkat uji dan PHP 8.3+ dengan cURL/OpenSSL dan BCMath atau GMP. Tanpa BCMath/GMP, Web Push tidak dianggap siap; polling saat halaman aktif tetap tersedia. Pada Windows, pastikan OPENSSL_CONF menunjuk file konfigurasi PHP aktif.
2. Operator membuat pasangan VAPID unik menggunakan Minishlink\WebPush\VAPID::createVapidKeys() secara privat. Simpan private key sebagai secret, jangan commit.
3. Hanya pada demo terisolasi yang disetujui, isi PAPAN_PUSH_ENABLED=true, PAPAN_PUSH_PUBLIC, PAPAN_PUSH_PRIVATE, PAPAN_PUSH_SUBJECT. Restart aplikasi. Akun latihan memilih Aktifkan notifikasi; tidak ada izin otomatis.
4. Jalankan php artisan papan:push-drain --send --watch. Hentikan Ctrl+C. Tanpa --send dan konfigurasi lengkap, worker menolak. 
5. Uji laporan fiktif dan perubahan status bersama kepada admin/ketua dan seluruh warga terverifikasi yang opt-in dalam RT yang sama; layar tertutup, logout, akses dicabut. Ketuk notifikasi untuk membuka halaman sesuai peran. Catat hasil tanpa koordinat pribadi.
6. Setelah latihan hentikan worker, nonaktifkan langganan, set PAPAN_PUSH_ENABLED=false. Jangan menyalakan push pada hasil restore; re-enroll perangkat.
7. Uji backend tanpa jaringan: php artisan test --compact --filter=PushTransportTest dan node --test tests/js/help-push.test.cjs.

Belum ada verifikasi pengiriman nyata ke HP fisik, layar terkunci, jaringan seluler, reliabilitas, atau SOP respons manusia. Hasil HTTP SSE lokal saat halaman terbuka bukan hasil eksperimen Web Push. Jangan mengandalkan simulasi ini untuk keadaan darurat; hubungi pengurus, petugas keamanan, atau layanan darurat setempat bila perlu.
