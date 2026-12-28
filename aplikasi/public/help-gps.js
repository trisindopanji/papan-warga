(() => {
    'use strict';
    const root = document.querySelector('[data-gps-form]');
    if (!root) return;
    const button = root.querySelector('[data-gps-button]');
    const clearButton = root.querySelector('[data-gps-clear]');
    const message = root.querySelector('[data-gps-message]');
    const manual = document.querySelector('[data-gps-manual]');
    const fields = ['lat','lon','accuracy','time'].map(key => root.querySelector('[data-gps-'+key+']'));
    const atHome = document.querySelector('[data-help-at-home]');
    const house = document.querySelector('[data-help-house]');
    const syncRequired = () => { manual.required = !fields[0].value && !atHome?.checked && !house?.value?.trim(); };
    atHome?.addEventListener('change', syncRequired);
    house?.addEventListener('input', syncRequired);
    let generation = 0;
    const reset = (text) => {
        generation++;
        fields.forEach(field => field.value = '');
        clearButton.hidden = true; syncRequired(); button.disabled = false;
        message.textContent = text;
    };
    reset('Lokasi belum diambil. Isi patokan manual atau ambil lokasi perangkat.');
    clearButton.addEventListener('click', () => reset('Koordinat dihapus. Gunakan patokan manual atau ambil ulang.'));
    button.addEventListener('click', () => {
        reset('Meminta izin dan lokasi perangkat...');
        if (!window.isSecureContext || !navigator.geolocation) {
            reset('Lokasi perangkat tidak tersedia: gunakan HTTPS/localhost atau masukkan patokan manual.'); return;
        }
        const attempt = generation; button.disabled = true;
        navigator.geolocation.getCurrentPosition(position => {
            if (attempt !== generation) return;
            const { latitude, longitude, accuracy } = position.coords;
            const timestamp = position.timestamp;
            if (![latitude,longitude,accuracy,timestamp].every(Number.isFinite) || Math.abs(latitude)>90 || Math.abs(longitude)>180 || accuracy<0 || accuracy>100000 || Date.now()-timestamp>300000 || timestamp>Date.now()+120000) {
                reset('Perangkat belum memberikan posisi yang valid dan baru. Coba lagi atau gunakan patokan manual.'); return;
            }
            fields[0].value = latitude.toFixed(7); fields[1].value = longitude.toFixed(7);
            fields[2].value = accuracy.toFixed(2); fields[3].value = String(Math.round(timestamp));
            manual.required = false; clearButton.hidden = false; button.disabled = false;
            message.textContent = 'Lokasi perangkat siap dikirim. Akurasi sekitar ±' + Math.round(accuracy) + ' meter.' +
                (accuracy > 100 ? ' Akurasi rendah; tambahkan patokan atau coba kembali di area terbuka.' : '') +
                ' Data belum dikirim sampai Anda mengirim simulasi.';
        }, error => {
            if (attempt !== generation) return;
            const reason = error.code===1 ? 'Izin lokasi ditolak.' : error.code===3 ? 'Waktu pengambilan lokasi habis.' : 'Lokasi perangkat tidak tersedia.';
            reset(reason + ' Gunakan patokan manual atau coba kembali.');
        }, { enableHighAccuracy:true, maximumAge:0, timeout:20000 });
    });
})();
