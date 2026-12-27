<p align="center">
  <img src="assets/logo-papan-warga.svg" width="280" alt="Logo Papan Warga">
</p>

<h1 align="center">Papan Warga</h1>
<p align="center"><strong>Mulai dari lingkungan sendiri.</strong><br>
Administrasi dan informasi RT/RW yang mudah diakses warga dan pengurus.</p>
<p align="center"><strong>Prarilis 0.1.0-alpha.1 · Satu instalasi per RT · PWA responsif</strong></p>

> **Status pengembangan:** versi lokal untuk percobaan dengan data fiktif. Prarilis sumber ini bukan aplikasi produksi. Jangan memakai data warga nyata, transaksi sungguhan, atau mengandalkannya sebagai layanan tanggap darurat.

## Tampilan aplikasi (data contoh)

<p align="center"><img src="assets/screenshots/dashboard-demo.png" width="780" alt="Dashboard pengurus dengan data contoh"></p>
<p align="center"><img src="assets/screenshots/mobile-login.png" width="260" alt="Halaman masuk warga dengan tombol instal PWA"></p>

## Kenapa Papan Warga?
Papan Warga dirancang untuk membantu pengurus dan warga mengelola data lingkungan, pengumuman, kegiatan, iuran dan kas tanpa proses administrasi yang rumit. Tampilan menggunakan bahasa Indonesia, navigasi sederhana dan dukungan HP.

Tujuan pemilik adalah aplikasi inti gratis, dapat dipasang mandiri, dan tidak bergantung pada akun pusat. Kelak setiap lingkungan dapat memilih server sendiri atau layanan hosted opsional di domain Papan Warga. Layanan hosted belum tersedia.

## Fitur yang sudah tersedia secara lokal
| Area | Cakupan |
| --- | --- |
| Akun | Administrator, ketua, sekretaris, bendahara, warga; verifikasi manual, pemulihan, pembatasan peran, audit perubahan pengurus |
| Rumah dan keluarga | Rumah, beberapa KK per rumah, anggota, status/pindah, impor CSV dan tautan akun terverifikasi |
| Informasi | Pengumuman, agenda dan aduan privat |
| Keuangan (simulasi) | Tagihan massal, pembayaran sebagian, verifikasi manual, bukti privat, buku kas, pembalik, CSV |
| Bantuan (simulasi) | GPS/patokan manual, status respons dan SSE saat halaman terbuka; fondasi Web Push opt-in, default OFF |
| CCTV (simulasi) | Inventaris area bersama, izin per kamera dan per akun dengan kedaluwarsa, pencabutan dan audit; tidak ada live stream |
| Operasional | PWA dan tombol instal, installer lokal, backup SQLite dan lampiran privat, restore terisolasi, cek rilis GitHub atas permintaan admin |

Lokasi perangkat fisik, notifikasi layar terkunci, kamera NVR, alarm fisik, hosting produksi dan pilot belum teruji. Versi ini hanya prarilis untuk pengembangan dan evaluasi dengan data contoh.

## Mulai mencoba
Prasyarat: PHP 8.3+, Composer 2, ekstensi pdo_sqlite, mbstring, openssl, curl, fileinfo. Antarmuka sudah menggunakan aset statis; Node tidak diperlukan untuk halaman utama, hanya untuk tes JavaScript atau SSE lokal opsional.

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
- [Riwayat perubahan](CHANGELOG.md)
- [Kontribusi](CONTRIBUTING.md) dan [pelaporan keamanan](SECURITY.md)

## Pengembangan
~~~sh
cd aplikasi
php artisan test --compact
node --test tests/js/*.test.cjs
composer audit --locked
~~~
Tes menggunakan data fiktif dan SQLite in-memory, bukan database operasional. Workflow GitHub Actions disiapkan untuk menjalankan pengujian dan audit setelah dipublikasikan; hasil CI remote belum ada. Jangan membagikan .env, database, credential, data warga, bukti pembayaran atau backup.

## Lisensi & penggunaan
Tujuan pemilik adalah kode dapat dipelajari, dimodifikasi dan digunakan secara gratis, dengan larangan menjual aplikasi asli maupun turunan. Ketentuan itu berbeda dari lisensi MIT yang ada pada repository lama, yang memperbolehkan penjualan. **Kode baru menggunakan [Lisensi Papan Warga Gratis 1.0](LICENSE), sesuai keputusan pemilik.** Ini adalah lisensi source-available, bukan lisensi OSI open source. Izin yang telah diberikan pada versi sebelumnya tidak ditarik; lihat [MIT versi lama](LICENSE-LEGACY-MIT).

Pemilik menetapkan ketentuan gratis dan pemisahan izin versi lama dalam LICENSE. Komponen pihak ketiga mengikuti lisensi masing-masing; [catatan pihak ketiga](THIRD_PARTY_NOTICES.md). Logo memiliki ketentuan terpisah, lihat [BRANDING.md](BRANDING.md).

## Papan Warga tetap gratis
Jika seseorang meminta pembayaran untuk mendapatkan atau mengaktifkan aplikasi, lisensi, langganan aplikasi, akses fitur, atau menjual ulang kode yang dicakup lisensi baru, **laporkan kepada pengelola resmi**.

Iuran RT bukan biaya aplikasi. Jasa pemasangan/hosting opsional boleh berbayar terpisah. Pelanggaran terverifikasi dapat ditindaklanjuti dengan permintaan penghentian distribusi/takedown melalui prosedur platform atau penolakan dukungan/pembaruan khusus. Tidak ada penghapusan data atau pemblokiran jarak jauh. [Panduan pelaporan pungutan](PELAPORAN_PUNGUTAN.md).

## Pengelola
Panji R. Trisindo — [trisindopanji](https://github.com/trisindopanji). Masukan dapat disampaikan melalui Issues dengan contoh fiktif. Jangan menyertakan identitas warga.
