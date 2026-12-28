/* Local simulation only. No push, location tracking, audio, or external requests. */
(() => {
    'use strict';
    const INTERVAL = 5000;
    const TIMEOUT = 4000;
    const $ = (root, selector) => root.querySelector(selector);
    const text = (node, value) => {
        if (node && node.textContent !== value) node.textContent = value;
    };
    const safeUrl = (url) => typeof url === 'string' && /^\/bantuan\/[0-9]+$/.test(url);
    const watch = (widget) => {
        const kind = widget.dataset.helpLive;
        const message = $(widget, '[data-live-message]');
        const connection = $(widget, '[data-live-connection]');
        const quick = kind === 'community' ? $(widget, '[data-community-quick]') : null;
        let timer;
        let controller;
        let running = false;
        let stopped = false;
        let streamConnected = false;
        let dirty = false;
        let lastEventSignature = null;
        const show = (data) => {
            if (kind === 'admin') {
                if (!Number.isInteger(data.pending) || !Number.isInteger(data.active) || !Number.isInteger(data.revision)) throw new Error('invalid response');
                text(message, data.pending > 0 ? data.pending + ' laporan latihan belum ditanggapi.' : 'Tidak ada laporan latihan menunggu respons.');
                widget.classList.toggle('has-pending', data.pending > 0);
                const changed = document.querySelector('[data-queue-changed]');
                if (changed && String(data.revision) !== changed.dataset.queueRevision) changed.hidden = false;
            } else if (kind === 'community') {
                const valid = row => row && Number.isSafeInteger(row.id) && row.id > 0 &&
                    ['pending','accepted','enroute','arrived','closed','cancelled'].includes(row.status) &&
                    typeof row.label === 'string' && typeof row.time === 'string';
                const validLocation = loc => loc && (loc.house === null || typeof loc.house === 'string') &&
                    typeof loc.house_verified === 'boolean' && (loc.landmark === null || typeof loc.landmark === 'string') &&
                    (loc.gps === null || (loc.gps && Number.isFinite(loc.gps.latitude) && Math.abs(loc.gps.latitude) <= 90 &&
                        Number.isFinite(loc.gps.longitude) && Math.abs(loc.gps.longitude) <= 180 &&
                        Number.isFinite(loc.gps.accuracy_m) && loc.gps.accuracy_m >= 0 && typeof loc.gps.time === 'string'));
                if (!Number.isInteger(data.pending) || data.pending < 0 || !Number.isInteger(data.active) ||
                    data.active < data.pending || !Array.isArray(data.cases) || !data.cases.every(row => valid(row) && (!row.location || (validLocation(row.location) && !['closed','cancelled'].includes(row.status))))) throw new Error('invalid response');
                text(message, data.pending ? data.pending + ' laporan RT menunggu tanggapan pengurus.' :
                    data.active ? data.active + ' laporan RT sedang ditangani.' : 'Tidak ada laporan RT aktif.');
                widget.classList.toggle('has-pending', data.pending > 0);
                if (quick) {
                    const row = data.cases.find(row => row.status === 'pending' && row.location) ||
                        data.cases.find(row => !['closed','cancelled'].includes(row.status) && row.location);
                    const loc = row?.location;
                    const parts = loc ? [loc.house ? (loc.house_verified ? 'Rumah terdaftar: ' : 'Rumah dilaporkan: ') + loc.house : '',
                        loc.landmark ? 'Patokan: ' + loc.landmark : '',
                        loc.gps ? 'GPS tersedia (buka pantau RT)' : ''] : [];
                    text(quick, parts.filter(Boolean).join(' | '));
                    quick.hidden = !loc;
                }
                const list = document.querySelector('[data-community-list]');
                const signature = JSON.stringify(data.cases);
                if (list && lastEventSignature !== signature) {
                    const fragment = document.createDocumentFragment();
                    if (!data.cases.length) {
                        const li = document.createElement('li'); li.className = 'empty';
                        li.textContent = 'Belum ada laporan aktif atau laporan selesai baru.'; fragment.append(li);
                    }
                    for (const row of data.cases) {
                        const li = document.createElement('li'); li.className = 'announcement-row';
                        const title = document.createElement('h3'); title.textContent = 'Laporan #' + row.id;
                        const badge = document.createElement('span'); badge.className = 'badge' + (row.status === 'pending' ? ' off' : ''); badge.textContent = row.label;
                        const time = document.createElement('p'); time.className = 'hint'; time.textContent = row.time;
                        li.append(title, badge, time);
                        if (row.location) {
                            const loc = row.location;
                            const box = document.createElement('div'); box.className = 'notice community-location';
                            const house = document.createElement('strong');
                            house.textContent = loc.house ? (loc.house_verified ? 'Rumah terdaftar pelapor: ' : 'Nomor rumah dilaporkan (belum terverifikasi): ') + loc.house : 'Nomor rumah belum tersedia';
                            box.append(house);
                            if (loc.landmark) {
                                const landmark = document.createElement('p'); landmark.textContent = 'Patokan kejadian: ' + loc.landmark; box.append(landmark);
                            }
                            const info = document.createElement('p'); info.className = 'hint';
                            if (loc.gps) {
                                const gps = loc.gps;
                                const point = document.createElement('p'); point.textContent = 'GPS: ' + gps.latitude.toFixed(6) + ', ' + gps.longitude.toFixed(6) + ' (akurasi sekitar ' + Math.round(gps.accuracy_m) + ' m)';
                                info.textContent = 'Titik saat laporan dibuat: ' + gps.time + '. Lokasi dari perangkat, belum diverifikasi; bukan pelacakan langsung.';
                                const map = document.createElement('a'); map.className = 'button secondary'; map.textContent = 'Buka titik di Google Maps';
                                map.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(gps.latitude + ',' + gps.longitude);
                                map.target = '_blank'; map.rel = 'noopener noreferrer'; map.referrerPolicy = 'no-referrer';
                                box.append(point, info, map);
                            } else {
                                info.textContent = 'GPS tidak tersedia. Gunakan patokan yang dilaporkan dan konfirmasi titik kejadian dengan pengurus. Rumah terdaftar bukan bukti lokasi kejadian.';
                                box.append(info);
                            }
                            li.append(box);
                        }
                        fragment.append(li);
                    }
                    list.replaceChildren(fragment); lastEventSignature = signature;
                }
            } else if (kind === 'resident') {
                if (data.case !== null && (!data.case || typeof data.case.label !== 'string' || !safeUrl(data.case.url))) throw new Error('invalid response');
                text(message, data.case ? (data.case.active ? 'Permintaan aktif: ' : 'Permintaan terakhir: ') + data.case.label : 'Belum ada simulasi bantuan.');
                const link = $(widget, '[data-live-link]');
                if (link && data.case) { link.href = data.case.url; text(link, 'Lihat status'); }
                if (link && !data.case) { link.href = '/bantuan'; text(link, 'Buka riwayat'); }
            } else if (kind === 'case') {
                if (typeof data.label !== 'string' || typeof data.status !== 'string' || !Array.isArray(data.events)) throw new Error('invalid response');
                text(message, data.label);
                text(document.querySelector('#case-heading'), data.label);
                const list = document.querySelector('#case-timeline');
                const signature = JSON.stringify(data.events);
                if (list && lastEventSignature !== signature) {
                    const fragment = document.createDocumentFragment();
                    for (const event of data.events) {
                        if (typeof event.label !== 'string' || typeof event.time !== 'string') throw new Error('invalid event');
                        const li = document.createElement('li');
                        const strong = document.createElement('strong'); strong.textContent = event.label;
                        const time = document.createElement('small'); time.textContent = event.time;
                        li.append(strong, time); fragment.append(li);
                    }
                    list.replaceChildren(fragment); lastEventSignature = signature;
                }
                if (['closed', 'cancelled'].includes(data.status)) { stopped = true; widget.classList.remove('live-offline'); text(connection, 'Simulasi sudah berakhir.'); return; }
            }
            text(connection, (streamConnected ? 'Realtime terhubung. ' : 'Cadangan pembaruan berkala. ') + 'Diperbarui ' + new Date().toLocaleTimeString('id-ID') + '. Hanya saat halaman terbuka.');
            widget.classList.remove('live-offline');
        };
        const schedule = () => {
            clearTimeout(timer);
            if (!stopped && !document.hidden && !streamConnected) timer = setTimeout(poll, INTERVAL);
        };
        const poll = async () => {
            if (stopped || document.hidden) return;
            if (running) { dirty = true; return; }
            dirty = false;
            running = true;
            controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), TIMEOUT);
            try {
                const response = await fetch(widget.dataset.url, {
                    method: 'GET', credentials: 'same-origin', cache: 'no-store',
                    headers: { 'Accept': 'application/json' }, signal: controller.signal
                });
                if (response.redirected || [401, 403, 404].includes(response.status)) {
                    stopped = true;
                    if (kind === 'community') {
                        text(message, 'Akses laporan RT tidak aktif.');
                        if (quick) { text(quick, ''); quick.hidden = true; }
                        document.querySelector('[data-community-list]')?.replaceChildren();
                        widget.classList.remove('has-pending');
                    }
                    widget.classList.add('live-offline');
                    text(connection, 'Akses sudah tidak aktif. Muat ulang atau masuk kembali.');
                    return;
                }
                if (!response.ok) throw new Error('request failed');
                show(await response.json());
            } catch (error) {
                if (kind === 'community') {
                    if (quick) { text(quick, ''); quick.hidden = true; }
                    document.querySelector('[data-community-list]')?.replaceChildren();
                    lastEventSignature = null;
                }
                widget.classList.add('live-offline');
                text(connection, 'Pembaruan terputus. Status terakhir mungkin sudah berubah. Periksa koneksi atau perbarui manual.');
            } finally {
                clearTimeout(timeout); running = false;
                if (dirty && !stopped && !document.hidden) poll(); else schedule();
            }
        };
        document.addEventListener('pw:help-stream', event => {
            streamConnected = Boolean(event.detail?.connected);
            clearTimeout(timer);
            if (!stopped) poll();
        });
        document.addEventListener('pw:help-changed', () => { if (!stopped) poll(); });
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) { clearTimeout(timer); if (controller && running) controller.abort(); }
            else { clearTimeout(timer); poll(); }
        });
        poll();
    };
    document.querySelectorAll('[data-help-live]').forEach(watch);
})();
