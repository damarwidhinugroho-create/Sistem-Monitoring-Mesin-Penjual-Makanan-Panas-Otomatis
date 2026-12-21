const button = document.querySelector('[data-alert-notification-enable]');

if (button) {
    const label = button.querySelector('[data-alert-notification-label]');
    const cursorKey = 'operator.alert-notifications.temperature-cursor.v1';
    const seenKey = (source, id) => `operator.alert-notifications.seen.${encodeURIComponent(source)}.${encodeURIComponent(id)}`;
    const audio = window.AudioContext ? new AudioContext() : null;
    const endpoint = button.dataset.feedUrl;
    const alertsUrl = button.dataset.alertsUrl;

    const updateButtonLabel = () => {
        if (!('Notification' in window)) {
            label.textContent = 'Notifikasi tidak tersedia';
        } else if (Notification.permission === 'granted') {
            label.textContent = 'Notifikasi aktif';
        } else if (Notification.permission === 'denied') {
            label.textContent = 'Izin diblokir di browser';
        } else {
            label.textContent = 'Izinkan notifikasi';
        }
    };

    updateButtonLabel();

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
        if (!('Notification' in window)) {
            label.textContent = 'Notifikasi tidak tersedia';
            return;
        }

        try {
            if (audio) {
                await audio.resume();
            }
            const permission = Notification.permission === 'default'
                ? await Notification.requestPermission()
                : Notification.permission;
            updateButtonLabel();
            if (permission === 'denied') {
                button.title = 'Izinkan notifikasi melalui pengaturan browser untuk situs ini.';
            }
        } catch (error) {
            console.error('Gagal mengaktifkan notifikasi alert.', error);
            label.textContent = 'Aktivasi notifikasi gagal';
        }
    });

    let polling = false;
    let currentAbortController = null;
    const pollTemperatureAlerts = async () => {
        if (polling || document.hidden) {
            return;
        }

        polling = true;
        const abortController = new AbortController();
        currentAbortController = abortController;
        let timedOut = false;
        const timeoutId = window.setTimeout(() => {
            timedOut = true;
            abortController.abort();
        }, 3500);

        try {
            const cursor = localStorage.getItem(cursorKey);
            const url = new URL(endpoint, window.location.href);
            if (cursor !== null) {
                url.searchParams.set('after', cursor);
            }

            const response = await fetch(url, {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: abortController.signal,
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
            if (!(error instanceof DOMException && error.name === 'AbortError' && !timedOut)) {
                console.error('Gagal memeriksa alert suhu baru.', error);
            }
        } finally {
            window.clearTimeout(timeoutId);
            currentAbortController = null;
            polling = false;
        }
    };

    pollTemperatureAlerts();
    window.setInterval(pollTemperatureAlerts, 15000);
    window.addEventListener('focus', () => {
        if (!document.hidden) {
            pollTemperatureAlerts();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            pollTemperatureAlerts();
        }
    });
    window.addEventListener('pagehide', () => {
        currentAbortController?.abort();
    }, { once: true });
}
