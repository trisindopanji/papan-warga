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
                const cancel = document.querySelector('#case-cancel');
                if (cancel && data.status !== 'pending') cancel.hidden = true;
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
                    widget.classList.add('live-offline');
                    text(connection, 'Akses sudah tidak aktif. Muat ulang atau masuk kembali.');
                    return;
                }
                if (!response.ok) throw new Error('request failed');
                show(await response.json());
            } catch (error) {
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
