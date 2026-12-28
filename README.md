<p align="center">
  <img src="assets/logo-papan-warga.svg" width="280" alt="Logo Papan Warga">
</p>

<h1 align="center">Papan Warga</h1>
<p align="center"><strong>Mulai dari lingkungan sendiri.</strong><br>
Gotong royong tetangga, informasi, dan administrasi RT/RW yang mudah diakses warga dan pengurus.</p>
<p align="center"><strong>Prarilis pengujian 0.1.0-alpha.2 · Satu instalasi per RT · PWA responsif</strong></p>

> **Status pengembangan:** v0.1.0-alpha.2 adalah prarilis pengujian. Paket resmi dan checksum tersedia setelah CI lulus pada [GitHub Releases](https://github.com/trisindopanji/papan-warga/releases). Hanya untuk percobaan dengan data fiktif, bukan aplikasi produksi atau layanan tanggap darurat. Jangan memakai data warga nyata atau transaksi sungguhan.

## Visi utama: tetangga saling membantu

Papan Warga berangkat dari semangat gotong royong: ketika ada tetangga yang membutuhkan pertolongan, warga satu RT dapat mengetahui kabar, membantu dengan aman, dan melihat perkembangan respons pengurus. Administrasi, informasi, iuran, dan kas mendukung tujuan ini agar lingkungan lebih terhubung dan tertata.

Pada alpha.2, alur **Minta bantuan** dan **Pantau bantuan RT** masih berupa simulasi lokal:

1. Warga terverifikasi mengajukan laporan dengan lokasi yang tersedia dan menyetujui pembagian nomor rumah, patokan, serta GPS kepada warga terverifikasi dalam RT yang sama selama laporan aktif.
2. Warga satu RT dapat menerima pemberitahuan dalam aplikasi saat halaman terbuka dan memantau status bersama. Papan menampilkan nomor rumah terdaftar pelapor atau nomor rumah kejadian yang dilaporkan (ditandai belum terverifikasi bila berbeda), patokan, serta titik GPS bila tersedia, lengkap dengan perkiraan akurasi, waktu pengambilan, dan tautan peta yang dibuka atas pilihan pengguna.
3. Hanya administrator dan ketua RT berwenang yang dapat memperbarui status: menunggu, diterima, menuju lokasi, sampai, selesai, atau membatalkan laporan yang masih menunggu. Nama, jenis bantuan, dan keterangan pribadi hanya untuk pelapor serta pengurus berwenang. Setelah selesai atau dibatalkan, lokasi tidak lagi tampil pada papan bersama; riwayat umum hanya menampilkan status.

Rumah terdaftar bukan bukti bahwa pelapor sedang berada di sana. GPS berasal dari perangkat saat laporan dibuat, bukan pelacakan langsung atau lokasi terverifikasi independen. Jangan sebarkan tangkapan layar lokasi, berkerumun, menghadapi ancaman, atau main hakim sendiri. Hubungi pengurus, petugas keamanan, atau layanan darurat setempat bila diperlukan. **Jangan mengandalkan simulasi ini untuk keadaan darurat nyata.** Lihat [panduan bantuan tetangga](aplikasi/PANDUAN.md#bantuan-tetangga-simulasi).

## Tampilan aplikasi (data contoh versi awal)

<p align="center"><img src="assets/screenshots/dashboard-demo.png" width="780" alt="Dashboard pengurus dengan data contoh"></p>
<p align="center"><img src="assets/screenshots/mobile-login.png" width="260" alt="Halaman masuk warga dengan tombol instal PWA"></p>

## Kenapa Papan Warga?
Selain bantuan tetangga, Papan Warga membantu pengurus dan warga mengelola data lingkungan, pengumuman, kegiatan, iuran dan kas tanpa proses administrasi yang rumit. Tampilan menggunakan bahasa Indonesia, navigasi sederhana dan dukungan HP.

Tujuan pemilik adalah aplikasi inti gratis, dapat dipasang mandiri, dan tidak bergantung pada akun pusat. Kelak setiap lingkungan dapat memilih server sendiri atau layanan hosted opsional di domain Papan Warga. Layanan hosted belum tersedia.

## Fitur yang sudah tersedia secara lokal
| Area | Cakupan |
| --- | --- |
| Bantuan tetangga (simulasi) | Pemberitahuan dalam aplikasi dan status bersama satu RT; lokasi dengan persetujuan, GPS/patokan/nomor rumah saat aktif; respons admin/ketua. SSE lokal dan polling saat halaman aktif; Web Push opt-in, default OFF |
| Akun | Administrator, ketua, sekretaris, bendahara, warga; verifikasi manual, pemulihan, pembatasan peran, audit perubahan pengurus |
| Rumah dan keluarga | Rumah, beberapa KK per rumah, anggota, status/pindah, impor CSV dan tautan akun terverifikasi |
| Informasi | Pengumuman, agenda dan aduan privat |
| Keuangan (simulasi) | Tagihan massal, pembayaran sebagian, verifikasi manual, bukti privat, buku kas, pembalik, CSV |
| CCTV (simulasi) | Inventaris area bersama, izin per kamera dan per akun dengan kedaluwarsa, pencabutan dan audit; tidak ada live stream |
| Operasional | PWA dan tombol instal, installer lokal, backup SQLite dan lampiran privat, restore terisolasi, cek rilis GitHub atas permintaan admin |

Lokasi GPS pada perangkat fisik, pengiriman Web Push nyata termasuk layar terkunci, kamera NVR, alarm fisik, hosting produksi dan pilot belum teruji. Versi ini hanya prarilis untuk pengembangan dan evaluasi dengan data contoh.

## Mulai mencoba
Prasyarat: PHP 8.3+, Composer 2, ekstensi pdo_sqlite, mbstring, openssl, curl, fileinfo, dan BCMath atau GMP. Antarmuka sudah menggunakan aset statis; Node tidak diperlukan untuk halaman utama, hanya untuk tes JavaScript atau SSE lokal opsional.

Dari folder repository:

~~~sh
cd aplikasi
composer setup
php artisan papan:install
php artisan serve --host=127.0.0.1 --port=8000
~~~

Buka **http://127.0.0.1:8000/login** (pengurus) atau **http://127.0.0.1:8000/masuk-warga** (warga). Installer menyiapkan database kosong dan APP_KEY baru serta menolak menimpa instalasi lama. Tidak ada kata sandi atau akun default. Tentukan administrator pertama melalui perintah interaktif. Prototipe awal dipertahankan pada arsip pengembangan lokal dan tidak disertakan dalam paket GitHub sampai hak asetnya ditinjau.

**Jangan membuka server development ke jaringan publik.** Gunakan HTTPS dan arahkan document root hanya ke aplikasi/public setelah gate keamanan produksi terpenuhi.

## Dokumentasi

- [Panduan penggunaan dan instalasi](aplikasi/PANDUAN.md)
- [Riwayat rilis dan batas pengujian](CHANGELOG.md)
- [Lisensi dan pelaporan pungutan](PELAPORAN_PUNGUTAN.md)
- [Latihan Web Push](aplikasi/PANDUAN_PUSH_LATIHAN.md)
- [Pembaruan versi dan rollback](aplikasi/PANDUAN_UPDATE.md)
- [Kontribusi](CONTRIBUTING.md) dan [pelaporan keamanan](SECURITY.md)

## Pengembangan
~~~sh
cd aplikasi
php artisan test --compact
node --test tests/js/*.test.cjs
composer audit --locked
~~~
Tes menggunakan data fiktif dan SQLite in-memory, bukan database operasional. Pemasangan bersih Windows PHP 8.3 dan Linux PHP 8.4: masing-masing 102 tes Laravel (1.854 assertions), 15 tes JavaScript, 28 migrasi; audit Composer bersih pada Linux. Uji HTTP SSE lokal pada tiga sesi fiktif mencatat 0,695–0,908 detik dan lokasi tidak tampil setelah laporan selesai; angka ini bukan jaminan waktu pemberitahuan di perangkat nyata. Uji tambahan SSE loopback dengan 40 koneksi fiktif menghasilkan 150 sinyal tepat sasaran tanpa sinyal lintas RT/instans. GitHub Actions memeriksa Ubuntu dan Windows PHP 8.3, pemasangan bersih serta penolakan pemasangan ulang tanpa mengubah data; lihat [hasil CI](https://github.com/trisindopanji/papan-warga/actions). Tes staging upgrade juga menggunakan file SQLite sementara dengan schema alpha.1 dan data fiktif. Jangan membagikan .env, database, credential, data warga, bukti pembayaran atau backup.

## Lisensi & penggunaan
Tujuan pemilik adalah kode dapat dipelajari, dimodifikasi dan digunakan secara gratis, dengan larangan menjual aplikasi asli maupun turunan. Ketentuan itu berbeda dari lisensi MIT yang ada pada repository lama, yang memperbolehkan penjualan. **Kode baru menggunakan [Lisensi Papan Warga Gratis 1.0](LICENSE), sesuai keputusan pemilik.** Ini adalah lisensi source-available, bukan lisensi OSI open source. Izin yang telah diberikan pada versi sebelumnya tidak ditarik; lihat [MIT versi lama](LICENSE-LEGACY-MIT).

Pemilik menetapkan ketentuan gratis dan pemisahan izin versi lama dalam LICENSE. Komponen pihak ketiga mengikuti lisensi masing-masing; [catatan pihak ketiga](THIRD_PARTY_NOTICES.md). Logo memiliki ketentuan terpisah, lihat [BRANDING.md](BRANDING.md).

## Papan Warga tetap gratis
Jika seseorang meminta pembayaran untuk mendapatkan atau mengaktifkan aplikasi, lisensi, langganan aplikasi, akses fitur, atau menjual ulang kode yang dicakup lisensi baru, **laporkan kepada pengelola resmi**.

Iuran RT bukan biaya aplikasi. Jasa pemasangan/hosting opsional boleh berbayar terpisah. Pelanggaran terverifikasi dapat ditindaklanjuti dengan permintaan penghentian distribusi/takedown melalui prosedur platform atau penolakan dukungan/pembaruan khusus. Tidak ada penghapusan data atau pemblokiran jarak jauh. [Panduan pelaporan pungutan](PELAPORAN_PUNGUTAN.md).

## Pengelola
Panji R. Trisindo — [trisindopanji](https://github.com/trisindopanji). Masukan dapat disampaikan melalui Issues dengan contoh fiktif. Jangan menyertakan identitas warga.
