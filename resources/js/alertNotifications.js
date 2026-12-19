const button = document.querySelector('[data-alert-notification-enable]');

if (button) {
    const cursorKey = 'operator.alert-notifications.temperature-cursor.v1';
    const seenKey = (source, id) => `operator.alert-notifications.seen.${encodeURIComponent(source)}.${encodeURIComponent(id)}`;
    const audio = window.AudioContext ? new AudioContext() : null;
    const endpoint = button.dataset.feedUrl;
    const alertsUrl = button.dataset.alertsUrl;

    if ('Notification' in window) {
        button.querySelector('span').textContent = Notification.permission === 'granted'
            ? (audio ? 'Notifikasi & suara aktif' : 'Notifikasi aktif; audio tidak tersedia')
            : Notification.permission === 'denied'
                ? 'Izinkan notifikasi di pengaturan browser'
                : 'Aktifkan notifikasi';
    }

    const playAlertSound = () => {
        if (!audio || audio.state !== 'running') {
            return;
        }

        const oscillator = audio.createOscillator();
        const volume = audio.createGain();
        const now = audio.currentTime;
        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(880, now);
        oscillator.frequency.setValueAtTime(660, now + 0.16);
        volume.gain.setValueAtTime(0.001, now);
        volume.gain.exponentialRampToValueAtTime(0.18, now + 0.02);
        volume.gain.exponentialRampToValueAtTime(0.001, now + 0.42);
        oscillator.connect(volume);
        volume.connect(audio.destination);
        oscillator.start(now);
        oscillator.stop(now + 0.43);
    };

    const notifyNewAlert = (alert) => {
        if (!alert || alert.id === undefined || alert.id === null
            || !alert.title || !alert.type || !alert.message) {
            throw new TypeError('Alert harus memiliki id, title, type, dan message.');
        }

        const id = String(alert.id);
        const key = seenKey(String(alert.source ?? alert.type), id);

        if (localStorage.getItem(key)) {
            return;
        }
        localStorage.setItem(key, '1');

        if (!('Notification' in window) || Notification.permission !== 'granted') {
            return;
        }

        const notification = new Notification(String(alert.title), {
            body: `${alert.type}: ${alert.message}`,
            tag: id,
            renotify: false,
        });
        notification.addEventListener('click', () => {
            window.focus();
            window.location.assign(alertsUrl);
        }, { once: true });
        playAlertSound();
    };

    window.notifyNewAlert = notifyNewAlert;

    button.addEventListener('click', async () => {
        const label = button.querySelector('span');

        if (!('Notification' in window)) {
            if (label) label.textContent = 'Browser tidak mendukung notifikasi';
            return;
        }

        try {
            if (audio) {
                await audio.resume();
            }
            const permission = Notification.permission === 'default'
                ? await Notification.requestPermission()
                : Notification.permission;
            if (label) label.textContent = permission === 'granted'
                ? (audio ? 'Notifikasi & suara aktif' : 'Notifikasi aktif; audio tidak tersedia')
                : 'Izinkan notifikasi di pengaturan browser';
        } catch (error) {
            console.error('Gagal mengaktifkan notifikasi alert.', error);
            if (label) label.textContent = 'Aktivasi notifikasi gagal';
        }
    });

    let polling = false;
    const pollTemperatureAlerts = async () => {
        if (polling) {
            return;
        }

        polling = true;
        try {
            const cursor = localStorage.getItem(cursorKey);
            const url = new URL(endpoint, window.location.href);
            if (cursor !== null) {
                url.searchParams.set('after', cursor);
            }

            const response = await fetch(url, {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(`Pemeriksaan alert suhu gagal (${response.status}).`);
            }

            const result = await response.json();
            if (cursor === null) {
                const current = Number(localStorage.getItem(cursorKey) ?? 0);
                localStorage.setItem(cursorKey, String(Math.max(current, result.latest_id)));
                return;
            }

            result.alerts.forEach(notifyNewAlert);
            const current = Number(localStorage.getItem(cursorKey) ?? 0);
            localStorage.setItem(cursorKey, String(Math.max(current, result.next_id)));
        } catch (error) {
            console.error('Gagal memeriksa alert suhu baru.', error);
        } finally {
            polling = false;
        }
    };

    pollTemperatureAlerts();
    window.setInterval(pollTemperatureAlerts, 5000);
    window.addEventListener('focus', pollTemperatureAlerts);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            pollTemperatureAlerts();
        }
    });
}
