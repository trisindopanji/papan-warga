# Perubahan

## 0.1.0-alpha.2 - prarilis pengujian, 28 Desember 2026
- **Fitur utama bantuan tetangga (simulasi lokal):** siaran pemberitahuan dalam aplikasi dan status bersama bagi seluruh warga terverifikasi satu RT saat halaman terbuka, dengan SSE lokal dan polling cadangan. Hanya administrator/ketua yang dapat mengubah status atau membatalkan laporan menunggu. Warga tidak melihat nama, jenis bantuan, maupun keterangan pribadi.
- Persetujuan berbagi lokasi pada laporan baru: nomor rumah terdaftar/dilaporkan, patokan, titik GPS bila tersedia dengan akurasi dan waktu, serta tautan peta opsional. Nomor rumah berbeda ditandai belum terverifikasi; rumah terdaftar bukan bukti lokasi saat ini. GPS merupakan titik saat laporan, bukan pelacakan langsung. Nomor rumah sumber dibekukan saat laporan. Laporan lama tidak otomatis berbagi lokasi; setelah selesai/dibatalkan papan bersama hanya menampilkan status umum.
- Panduan bantuan aman: koordinasi dengan pengurus/petugas bila perlu; jangan konfrontasi, berkerumun, main hakim sendiri, atau menyebarkan lokasi. Web Push opt-in tetap default OFF; payload generik tanpa lokasi, baru diuji dengan transport palsu.
- Menu Android untuk pengurus/warga: ikon SVG, akses cepat dan navigasi bawah, diuji 320-1440 px.
- Pemeriksaan Linux menemukan bahwa Web Push memerlukan BCMath atau GMP untuk menghindari kegagalan pada saat membuat transport. Installer, doctor, status kesiapan push, dokumentasi, dan CI kini memeriksa prasyarat tersebut.
- Panduan pemasangan memperjelas penanganan timeout Composer. CI kandidat menambahkan matriks Ubuntu/Windows dan pemeriksaan database kosong, integritas, APP_KEY, push nonaktif serta penolakan instalasi ulang tanpa mengubah konfigurasi/database.
- Persetujuan transaksi kas manual opsional; pengaju dan admin/ketua peninjau harus berbeda. Persetujuan ulang tidak menambah saldo ganda.
- Tutup buku bulanan yang mengunci tanggal lampau, cek transaksi pending, dan publikasi agregat terpisah bagi warga terverifikasi.
- Lampiran pengumuman dan agenda latihan, maksimal 1 MB, JPG/PNG/PDF, hanya draf dapat diedit; download privat mengikuti status publikasi, dengan SHA256. Isi tersimpan dalam database backup.
- Logo RT opsional max 512 KB, JPG/PNG; merek Papan Warga tetap. Logo dan lampiran diperiksa integritasnya saat backup.
- Perintah operator papan:upgrade-stage memulihkan backup SQLite ke folder baru, memigrasikan hanya salinan terisolasi, menjalankan doctor dan memverifikasi snapshot baru. Backup/instalasi sebelumnya tetap utuh; tidak mengalihkan layanan secara otomatis. Riwayat migrasi tidak dikenal, backup rusak, folder tujuan yang sudah ada, koneksi salah, dan doctor gagal ditolak.
- Latihan versi alpha.1 ke alpha.2 dengan 24 migrasi awal, akun, rumah/KK, iuran, kas dan bukti fiktif terjaga pada salinan terisolasi.

**Verifikasi sebelum rilis:** Windows PHP 8.3 dan Linux PHP 8.4 masing-masing 102 tes Laravel / 1.854 assertions, 15 JS lulus; 28 migrasi uji. Audit Composer bersih pada Linux. Uji HTTP SSE pada tiga sesi fiktif: 0,695-0,908 detik; lokasi tidak tampil di papan bersama setelah laporan selesai. Uji tambahan SSE loopback 40 koneksi fiktif: 150 sinyal tepat sasaran, nol lintas RT/instans; batas kapasitas dan koneksi ulang lulus. Paket resmi diterbitkan hanya jika [CI GitHub](https://github.com/trisindopanji/papan-warga/actions) lulus. GPS perangkat fisik, Web Push nyata termasuk layar terkunci, hosting, pilot, migrasi produksi, dan pemindaian malware masih perlu diuji. Jangan mengandalkan simulasi untuk keadaan darurat nyata.

## 0.1.0-alpha.1 — 27 Desember 2026
- Fondasi Laravel 13, satu instalasi per RT, peran pengurus dan verifikasi warga.
- Rumah, keluarga/KK, anggota dan impor CSV dengan preview serta audit.
- Pengumuman, agenda, aduan.
- Simulasi iuran, bukti privat dan buku kas dengan pembalik.
- Simulasi bantuan GPS, SSE lokal dan fondasi Web Push opt-in (default nonaktif).
- Akun pengurus: aktivasi/pemulihan, perubahan peran, pencabutan sesi dan audit.
- CCTV: inventaris dan izin sementara latihan, tanpa kamera live.
- PWA, layout HP, installer lintas OS, snapshot/restore SQLite dan checklist rilis.
- Menu pemeriksaan rilis GitHub dan panduan upgrade/rollback; belum auto-install.
- Lisensi Papan Warga Gratis 1.0, pemberitahuan dan jalur pelaporan pungutan tidak sah.

**Batas:** tidak untuk data warga nyata, transaksi sungguhan, atau tanggap darurat. Uji HP fisik, perangkat kamera, produksi HTTPS dan pilot belum selesai.

### Verifikasi prarilis
- Pemasangan bersih Windows: 117 dependency Composer terkunci, 24 migrasi, 0 akun/RT bawaan; installer menolak pengulangan tanpa mengubah konfigurasi/database.
- 87 tes Laravel / 1.428 assertions dan 11 tes JavaScript lulus pada salinan bersih dengan sumber terakhir; audit Composer tidak melaporkan advisory saat diperiksa.
- HTTP lokal halaman login, warga, kebijakan gratis, manifest dan favicon 200. Menu cek pembaruan teruji dengan respons API palsu serta pembacaan rilis publik GitHub.
- GitHub Actions Ubuntu/PHP 8.3 berhasil pada pemeriksaan awal: https://github.com/trisindopanji/papan-warga/actions/runs/52054663312. Hosting produksi dan uji perangkat fisik masih terbuka.
