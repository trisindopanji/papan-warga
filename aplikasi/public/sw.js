/* Network-only PWA: no private data, page cache, offline writes, or offline writes. Push only displays generic drill alerts. */
self.addEventListener('install', event => {
    event.waitUntil(self.skipWaiting());
});
self.addEventListener('activate', event => {
    event.waitUntil(self.clients.claim());
});
self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET' || event.request.mode !== 'navigate' ||
        new URL(event.request.url).origin !== self.location.origin) return;
    event.respondWith(
        fetch(event.request, {cache: 'no-store'}).catch(() => new Response(
            '<!DOCTYPE html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Papan Warga - Offline</title><body style="font:18px system-ui;background:#f7f4eb;color:#173e31;padding:24px"><h1>Belum terhubung</h1><p>Papan Warga memerlukan koneksi untuk menampilkan data terbaru dan mengirim permintaan.</p><p>Jika mendesak, gunakan jalur darurat lain dan hubungi petugas secara langsung. Coba muat ulang setelah koneksi kembali.</p><p>Tidak ada data warga disimpan untuk penggunaan offline.</p></body></html>',
            {status: 503, statusText: 'Offline', headers: {'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store'}}
        ))
    );
});self.addEventListener('push', event => {
    let kind; try { kind=event.data.json().kind; } catch { return; }
    if(!['new','update'].includes(kind)) return;
    event.waitUntil(self.registration.showNotification('Papan Warga - Latihan', {
        body:kind==='new'?'Ada permintaan latihan bantuan baru. Buka aplikasi untuk memeriksa.':'Status latihan bantuan berubah. Buka aplikasi untuk memeriksa.',
        icon:new URL('pwa-icons/icon-192.png',self.registration.scope).href,
        tag:'papan-warga-latihan',data:{kind}
    }));
});
self.addEventListener('notificationclick',event=>{
    event.notification.close();
    const path=event.notification.data?.kind==='new'?'respons-bantuan':'bantuan';
    event.waitUntil(self.clients.openWindow(new URL(path,self.registration.scope).href));
});
