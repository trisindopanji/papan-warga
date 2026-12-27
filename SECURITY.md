# Keamanan Papan Warga

Status saat ini: calon versi prarilis untuk pengujian lokal dengan data fiktif. Belum ada versi produksi yang dinyatakan didukung. Jangan menjadikan simulasi bantuan, GPS, CCTV, maupun push sebagai saluran darurat nyata.

## Pelaporan

Jika menemukan kerentanan, gunakan fitur **Report a vulnerability** pada tab Security repository bila tersedia. Jika belum tersedia, minta jalur komunikasi privat kepada pengelola melalui profil GitHub. Jangan membuat issue publik yang berisi kredensial, token, koordinat, data warga, bukti pembayaran, atau cara mengakses data pihak lain.

Sertakan versi/commit, langkah reproduksi yang memakai data sendiri atau fiktif, dampak, dan saran perbaikan. Jangan menguji instalasi orang lain tanpa izin. Tidak ada jaminan waktu respons tertentu.

## Instalasi

- Gunakan satu instalasi dan database per RT, akun pengurus individual dan kata sandi unik.
- Document root server wajib menunjuk ke folder aplikasi/public, bukan root repository.
- APP_DEBUG=false; jangan commit .env, database, kunci SSE/VAPID, session, backup, atau dokumen unggahan.
- Simpan backup sensitif secara privat, terenkripsi, dan uji restore di salinan terisolasi.
- Jangan mengekspos php artisan serve ke internet. Hosted/HTTPS, kontrol akses fisik dan SOP produksi masih perlu validasi.
- Perbarui dependency setelah perubahan diuji dan backup tersedia. Tidak ada audit keamanan menyeluruh yang diklaim.
