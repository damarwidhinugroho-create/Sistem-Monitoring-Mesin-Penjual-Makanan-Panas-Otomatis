const logoutForm = document.querySelector('[data-session-logout-form]');

if (logoutForm) {
    const timeoutMinutes = 10;
    const timeoutMilliseconds = timeoutMinutes * 60 * 1000;
    let lastActivity = Date.now();
    let timeoutId;
    let loggingOut = false;

    const logout = async () => {
        if (loggingOut) {
            return;
        }

        loggingOut = true;
        clearTimeout(timeoutId);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        try {
            const response = await fetch(logoutForm.action, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': csrfToken || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: new URLSearchParams({
                    _token: csrfToken || '',
                }),
            });

            if (response.ok) {
                const data = await response.json();
                window.location.replace(data.redirect || '/login');
                return;
            }
        } catch {
            // Redirect anyway if the logout request cannot be completed.
        }

        window.location.replace('/login');
    };

    const resetActivityTimer = () => {
        lastActivity = Date.now();
        clearTimeout(timeoutId);
        timeoutId = window.setTimeout(logout, timeoutMilliseconds);
    };

    const activityEvents = ['pointerdown', 'pointermove', 'keydown', 'touchstart', 'scroll'];
    activityEvents.forEach((eventName) => {
        window.addEventListener(eventName, resetActivityTimer, { passive: true });
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible') {
            return;
        }

        if (Date.now() - lastActivity >= timeoutMilliseconds) {
            logout();
        } else {
            resetActivityTimer();
        }
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    resetActivityTimer();
}
