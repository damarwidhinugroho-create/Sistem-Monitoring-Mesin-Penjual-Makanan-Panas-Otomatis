const button = document.querySelector('[data-alert-notification-enable]');

if (button) {
    const label = button.querySelector('[data-alert-notification-label]');
    const cursorKey = 'operator.alert-notifications.temperature-cursor.v2';
    const systemCursorKey = 'operator.alert-notifications.system-cursor.v1';
    const pageTransitionKey = 'saji:page-transition-destination';
    const seenKey = (source, id) => `operator.alert-notifications.seen.${encodeURIComponent(source)}.${encodeURIComponent(id)}`;
    const audio = window.AudioContext ? new AudioContext() : null;
    const endpoint = button.dataset.feedUrl;
    const alertsUrl = button.dataset.alertsUrl;

    if (!sessionStorage.getItem(pageTransitionKey)) {
        sessionStorage.removeItem(cursorKey);
        sessionStorage.removeItem(systemCursorKey);
    }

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

        const appendBanner = (messageText, url, ids) => {
            const banner = document.createElement('div');
            banner.className = 'critical-alert-banner';
            banner.setAttribute('role', 'alert');
            if (ids.length === 1) {
                banner.dataset.criticalAlertId = ids[0];
            }

            const link = document.createElement('a');
            link.className = 'critical-alert-banner__link';
            link.href = url || alertsUrl;

            const dot = document.createElement('span');
            dot.className = 'critical-alert-banner__dot';
            dot.setAttribute('aria-hidden', 'true');

            const message = document.createElement('span');
            message.className = 'critical-alert-banner__message';
            message.textContent = messageText;
            link.append(dot, message);

            const dismissBtn = document.createElement('button');
            dismissBtn.type = 'button';
            dismissBtn.className = 'critical-alert-banner__dismiss';
            dismissBtn.dataset.criticalAlertDismiss = ids.join(' ');
            dismissBtn.setAttribute(
                'aria-label',
                ids.length > 1 ? 'Tutup ringkasan alert critical' : 'Tutup peringatan',
            );
            dismissBtn.textContent = '×';

            banner.append(link, dismissBtn);
            bannerStack.append(banner);
        };

        const groupThreshold = Number(bannerStack.dataset.criticalAlertGroupThreshold);
        if (visibleItems.length >= groupThreshold) {
            appendBanner(
                `Ada ${visibleItems.length} alert critical yang belum terselesaikan. Segera periksa!. ➤`,
                visibleItems[0].url,
                visibleItems.map((item) => String(item.id)),
            );
            return;
        }

        visibleItems.forEach((item) => {
            appendBanner(String(item.message ?? ''), item.url, [String(item.id)]);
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
            const ids = id.split(/\s+/).filter(Boolean);
            if (ids.length === 0) {
                return;
            }
            const dismissed = readDismissed();
            ids.forEach((alertId) => dismissed.add(alertId));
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
            const cursor = sessionStorage.getItem(cursorKey);
            const systemCursor = JSON.parse(sessionStorage.getItem(systemCursorKey) ?? 'null');
            const url = new URL(endpoint, window.location.href);
            if (cursor !== null) {
                url.searchParams.set('after', cursor);
            }
            if (systemCursor?.at) {
                url.searchParams.set('after_system_at', systemCursor.at);
                url.searchParams.set('after_system_id', String(systemCursor.id));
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
                sessionStorage.setItem(cursorKey, String(Number(result.latest_id) || 0));
            } else {
                result.alerts.forEach(notifyNewAlert);
                const current = Number(cursor) || 0;
                sessionStorage.setItem(cursorKey, String(Math.max(current, Number(result.next_id) || 0)));
            }

            if (systemCursor === null) {
                sessionStorage.setItem(systemCursorKey, JSON.stringify({
                    at: result.latest_system_at,
                    id: Number(result.latest_system_id) || 0,
                }));
            } else {
                (result.system_alerts ?? []).forEach(notifyNewAlert);
                sessionStorage.setItem(systemCursorKey, JSON.stringify({
                    at: result.next_system_at,
                    id: Number(result.next_system_id) || 0,
                }));
            }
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
