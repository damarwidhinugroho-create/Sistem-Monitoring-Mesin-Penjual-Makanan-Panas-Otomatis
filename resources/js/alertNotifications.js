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

    const bannerStack = document.querySelector('[data-critical-alert-stack]');
    const dismissedKey = 'operator.critical-banner.dismissed.v1';
    const readDismissed = () => {
        try {
            const parsed = JSON.parse(sessionStorage.getItem(dismissedKey) ?? '[]');
            return new Set(Array.isArray(parsed) ? parsed.map(String) : []);
        } catch {
            return new Set();
        }
    };
    const writeDismissed = (set) => {
        try {
            sessionStorage.setItem(dismissedKey, JSON.stringify([...set]));
        } catch {
            // Abaikan error storage.
        }
    };

    const renderCriticalBanners = (items) => {
        if (!bannerStack) {
            return;
        }
        const dismissed = readDismissed();
        const visibleItems = (Array.isArray(items) ? items : [])
            .filter((item) => item && item.id !== undefined && !dismissed.has(String(item.id)));

        bannerStack.replaceChildren();
        bannerStack.hidden = visibleItems.length === 0;

        visibleItems.forEach((item) => {
            const banner = document.createElement('div');
            banner.className = 'critical-alert-banner';
            banner.dataset.criticalAlertId = String(item.id);
            banner.setAttribute('role', 'alert');

            const link = document.createElement('a');
            link.className = 'critical-alert-banner__link';
            link.href = item.url || alertsUrl;

            const dot = document.createElement('span');
            dot.className = 'critical-alert-banner__dot';
            dot.setAttribute('aria-hidden', 'true');

            const message = document.createElement('span');
            message.className = 'critical-alert-banner__message';
            message.textContent = String(item.message ?? '');
            link.append(dot, message);

            const dismissBtn = document.createElement('button');
            dismissBtn.type = 'button';
            dismissBtn.className = 'critical-alert-banner__dismiss';
            dismissBtn.dataset.criticalAlertDismiss = String(item.id);
            dismissBtn.setAttribute('aria-label', 'Tutup peringatan');
            dismissBtn.textContent = '×';

            banner.append(link, dismissBtn);
            bannerStack.append(banner);
        });
    };

    const updateSidebarBadges = (counts) => {
        if (!counts || typeof counts !== 'object') {
            return;
        }
        const alertsLink = document.querySelector(`.sidebar__navigation a[href="${alertsUrl}"]`)
            ?? document.querySelector('.sidebar__navigation a[href$="/alerts"]');
        if (!alertsLink) {
            return;
        }

        const critical = Math.max(0, Number(counts.critical) || 0);
        const warning = Math.max(0, Number(counts.warning) || 0);
        let badgesWrapper = alertsLink.querySelector('.sidebar__badges');

        if (critical === 0 && warning === 0) {
            badgesWrapper?.remove();
            return;
        }

        if (!badgesWrapper) {
            badgesWrapper = document.createElement('span');
            badgesWrapper.className = 'sidebar__badges';
            alertsLink.append(badgesWrapper);
        }

        badgesWrapper.replaceChildren();
        if (critical > 0) {
            const badge = document.createElement('span');
            badge.className = 'sidebar__badge sidebar__badge--critical';
            badge.setAttribute('aria-label', `${critical} alert critical belum diselesaikan`);
            badge.textContent = String(critical);
            badgesWrapper.append(badge);
        }
        if (warning > 0) {
            const badge = document.createElement('span');
            badge.className = 'sidebar__badge sidebar__badge--warning';
            badge.setAttribute('aria-label', `${warning} alert warning belum diselesaikan`);
            badge.textContent = String(warning);
            badgesWrapper.append(badge);
        }
    };

    if (bannerStack) {
        try {
            const initialItems = JSON.parse(bannerStack.dataset.initialCriticalAlerts ?? '[]');
            renderCriticalBanners(initialItems);
        } catch {
            // Biarkan render server.
        }

        bannerStack.addEventListener('click', (event) => {
            const dismissBtn = event.target instanceof Element
                ? event.target.closest('[data-critical-alert-dismiss]')
                : null;
            if (!dismissBtn) {
                return;
            }
            const id = String(dismissBtn.dataset.criticalAlertDismiss);
            const dismissed = readDismissed();
            dismissed.add(id);
            writeDismissed(dismissed);
            dismissBtn.closest('.critical-alert-banner')?.remove();
            if (bannerStack.children.length === 0) {
                bannerStack.hidden = true;
            }
        });
    }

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
            if (Array.isArray(result.critical_alerts)) {
                renderCriticalBanners(result.critical_alerts);
            }
            if (result.sidebar_counts) {
                updateSidebarBadges(result.sidebar_counts);
            }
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
