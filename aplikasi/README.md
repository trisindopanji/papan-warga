# Papan Warga — aplikasi

Folder Laravel 13 untuk satu instalasi per RT. Calon prarilis lokal, belum untuk produksi.

## Pemasangan baru
PHP 8.3+ (pdo_sqlite, mbstring, openssl, curl, fileinfo), Composer 2. Node hanya diperlukan untuk tes JS atau SSE opsional; antarmuka memakai aset statis.

Jalankan dari folder ini:
1. composer setup
2. php artisan papan:install
3. php artisan serve --host=127.0.0.1 --port=8000
4. Buka http://127.0.0.1:8000/login atau /masuk-warga.

Installer menolak .env atau database yang sudah ada. Tidak ada akun default. Jangan gunakan perintah migrate:fresh pada database yang ingin dipertahankan.

## Pengujian
- php artisan test --compact
- node --test tests/js/*.test.cjs
- composer audit --locked

Tes memakai SQLite in-memory dan key uji per proses. Windows Laragon: jika OpenSSL tidak dapat membuat kunci, arahkan OPENSSL_CONF pada proses terminal ke extras/ssl/openssl.cnf dari distribusi PHP aktif.

Lihat [PANDUAN.md](PANDUAN.md), [PANDUAN_UPDATE.md](PANDUAN_UPDATE.md), dan [PANDUAN_PUSH_LATIHAN.md](PANDUAN_PUSH_LATIHAN.md).

Sumber kode kerangka Laravel mengikuti ketentuan lisensinya sendiri. Kode baru Papan Warga mengikuti Lisensi Papan Warga Gratis 1.0; lihat LICENSE di root dan catatan lisensi. 
