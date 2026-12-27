# Perubahan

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
