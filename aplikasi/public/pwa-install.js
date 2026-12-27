(function () {
    'use strict';
    const manifest = document.querySelector('link[rel="manifest"]');
    if (!manifest) return;

    let pendingPrompt = null;
    let panel = null;
    let action = null;
    let status = null;
    let installing = false;
    let accepted = false;
    const standaloneMedia = window.matchMedia ? window.matchMedia('(display-mode: standalone)') : null;
    const standalone = () => !!((standaloneMedia && standaloneMedia.matches) || navigator.standalone);
    const secure = () => window.isSecureContext === true;
    const isAppleMobile = () => /iPad|iPhone|iPod/.test(navigator.userAgent || '') ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    function render() {
        if (!panel) return;
        panel.hidden = standalone();
        action.hidden = accepted;
        action.disabled = installing;
    }

    function manualHelp() {
        if (!secure()) {
            return 'Akses melalui HTTPS atau localhost agar instal aplikasi tersedia. Alamat HTTP jaringan lokal belum mendukung pemasangan.';
        }
        if (isAppleMobile()) {
            return 'Di Safari, buka menu Bagikan, pilih Tambah ke Layar Utama, lalu konfirmasi.';
        }
        return 'Buka menu browser dan pilih Instal aplikasi atau Tambahkan ke layar utama, jika tersedia. Jika sudah terpasang, buka Papan Warga dari ikon perangkat.';
    }

    async function install() {
        if (standalone() || installing || accepted) return;
        if (!pendingPrompt) {
            status.textContent = manualHelp();
            return;
        }
        const prompt = pendingPrompt;
        pendingPrompt = null; // browser events are single use
        installing = true;
        status.textContent = 'Konfirmasikan pemasangan di browser.';
        render();
        try {
            await prompt.prompt();
            const choice = await prompt.userChoice;
            if (choice && choice.outcome === 'accepted') {
                accepted = true;
                status.textContent = 'Pemasangan diterima. Tunggu hingga browser menyelesaikannya.';
                status.tabIndex = -1;
                status.focus();
            } else {
                status.textContent = 'Pemasangan dibatalkan. Kamu dapat memasang kapan saja melalui menu browser.';
            }
        } catch {
            status.textContent = manualHelp();
        } finally {
            installing = false;
            render();
        }
    }

    window.addEventListener('beforeinstallprompt', function (event) {
        if (standalone()) return;
        event.preventDefault();
        pendingPrompt = event;
        if (status) status.textContent = 'Buka langsung dari ikon perangkat, tanpa perlu mengetik alamat lagi.';
        render();
    });
    window.addEventListener('appinstalled', function () {
        accepted = true;
        pendingPrompt = null;
        if (status) status.textContent = 'Papan Warga telah terpasang.';
        render();
    });

    function init() {
        const region = document.querySelector('.login-card') || document.querySelector('main');
        if (!region || document.getElementById('pwa-install-panel')) return;
        panel = document.createElement('aside');
        panel.id = 'pwa-install-panel';
        panel.className = 'pwa-install-panel';
        panel.setAttribute('aria-label', 'Instal Papan Warga');
        const copy = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = 'Papan Warga di perangkatmu';
        status = document.createElement('p');
        status.id = 'pwa-install-status';
        status.className = 'hint';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        status.textContent = secure()
            ? 'Buka aplikasi dari layar utama HP atau desktop.'
            : 'Instal tersedia melalui HTTPS atau localhost.';
        copy.append(title, status);
        action = document.createElement('button');
        action.type = 'button';
        action.className = 'secondary pwa-install-button';
        action.textContent = 'Instal Papan Warga';
        action.setAttribute('aria-describedby', status.id);
        action.addEventListener('click', install);
        panel.append(copy, action);
        region.prepend(panel);
        render();
        if (standaloneMedia && typeof standaloneMedia.addEventListener === 'function') {
            standaloneMedia.addEventListener('change', render);
        }
        if (secure() && navigator.serviceWorker) {
            const worker = new URL('sw.js', manifest.href);
            const scope = new URL('./', manifest.href);
            if (worker.origin === window.location.origin) {
                navigator.serviceWorker.register(worker.href, {scope: scope.href}).then(() => {
                    panel.dataset.workerRegistered = 'true';
                }).catch(() => {
                    panel.dataset.workerRegistered = 'false';
                });
            }
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
})();