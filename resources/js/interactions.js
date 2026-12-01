import { navigateWithPageLoading } from './pageNavigation';

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const motionStyles = getComputedStyle(document.documentElement);
const loadingDelay = Number.parseFloat(motionStyles.getPropertyValue('--motion-loading-delay')) || 150;
const minimumLoadingDuration = Number.parseFloat(motionStyles.getPropertyValue('--motion-loading-min-duration')) || 180;

export function setButtonLoading(button, loadingText) {
    if (!button || button.dataset.loading === 'true') {
        return false;
    }

    button.dataset.loading = 'true';
    button.dataset.originalHtml = button.innerHTML;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.dataset.loadingText = loadingText;
    button.dataset.loadingTimer = String(window.setTimeout(() => {
        if (button.dataset.loading !== 'true') return;
        delete button.dataset.loadingTimer;
        button.dataset.loadingShownAt = String(performance.now());
        button.classList.add('is-loading');
        const indicator = document.createElement('span');
        indicator.className = 'button-loading-indicator';
        indicator.setAttribute('aria-hidden', 'true');
        const label = document.createElement('span');
        label.className = 'visually-hidden';
        label.textContent = button.dataset.loadingText;
        button.replaceChildren(indicator, label);
    }, loadingDelay));
    return true;
}

export function clearButtonLoading(button, restoredText) {
    if (!button) {
        return;
    }

    const showTimer = Number(button.dataset.loadingTimer);
    if (showTimer) {
        window.clearTimeout(showTimer);
        delete button.dataset.loadingTimer;
    }

    const finish = (text = restoredText) => {
        delete button.dataset.loading;
        button.disabled = false;
        button.removeAttribute('aria-busy');
        button.classList.remove('is-loading');
        button.innerHTML = text ?? button.dataset.originalHtml ?? button.innerHTML;
        delete button.dataset.originalHtml;
        delete button.dataset.loadingText;
        delete button.dataset.loadingShownAt;
        delete button.dataset.loadingRestoreTimer;
        delete button.dataset.restoreHtml;
    };

    if (button.dataset.loadingShownAt && !button.dataset.loadingRestoreTimer) {
        const shownFor = performance.now() - Number(button.dataset.loadingShownAt);
        const remaining = minimumLoadingDuration - shownFor;
        if (remaining > 0) {
            button.dataset.restoreHtml = restoredText ?? '';
            button.dataset.loadingRestoreTimer = String(window.setTimeout(() => {
                finish(button.dataset.restoreHtml || undefined);
            }, remaining));
            return;
        }
    } else if (button.dataset.loadingRestoreTimer) {
        return;
    }

    finish(restoredText);
}

export function showToast(message, tone = 'success', actionLabel = null, action = null) {
    let region = document.querySelector('[data-toast-region]');

    if (!region) {
        region = document.createElement('div');
        region.className = 'toast-region';
        region.dataset.toastRegion = '';
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'true');
        document.body.append(region);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast--${tone}`;
    toast.setAttribute('role', tone === 'error' ? 'alert' : 'status');
    toast.textContent = message;
    if (actionLabel && typeof action === 'function') {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'toast__action';
        button.textContent = actionLabel;
        button.addEventListener('click', () => {
            button.disabled = true;
            action();
        });
        toast.append(button);
    }
    region.append(toast);
    window.requestAnimationFrame(() => toast.classList.add('toast--visible'));

    window.setTimeout(() => {
        toast.classList.remove('toast--visible');
        window.setTimeout(() => toast.remove(), reduceMotion.matches ? 20 : 220);
    }, 3200);
}

document.querySelectorAll('[data-slot-dialog] form, .login-form, .sidebar__account form').forEach((form) => {
    form.addEventListener('submit', () => {
        if (form.classList.contains('login-form') || form.closest('.sidebar__account')) {
            return;
        }
        const submit = form.querySelector('[type="submit"]');
        if (submit) {
            setButtonLoading(submit, submit.closest('.login-form') ? 'MEMPROSES...' : 'MENYIMPAN...');
        }
    });
});

document.querySelectorAll('[data-count-up]').forEach((element) => {
    const value = Number(element.dataset.countUp);
    if (!Number.isFinite(value) || reduceMotion.matches) {
        return;
    }

    const prefix = element.dataset.countPrefix ?? '';
    const suffix = element.dataset.countSuffix ?? '';
    const duration = 650;
    const startedAt = performance.now();

    const step = (now) => {
        const progress = Math.min(1, (now - startedAt) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        element.textContent = prefix + Math.round(value * eased).toLocaleString('id-ID') + suffix;
        if (progress < 1) {
            window.requestAnimationFrame(step);
        }
    };

    window.requestAnimationFrame(step);
});

document.querySelectorAll('.surface, .chart-card, .stat-card, .slot-card').forEach((element, index) => {
    if (!element.classList.contains('reveal')) {
        element.style.setProperty('--reveal-delay', `${Math.min(index * 45, 270)}ms`);
        element.classList.add('reveal');
    }
});

const loginForm = document.querySelector('.login-form');

const usernameInput = document.querySelector('#username');
const passwordInput = document.querySelector('#login-password');
const loginLed = document.querySelector('.vending-login-screen__led');
const keypadKeys = document.querySelectorAll('.vending-side-panel__keypad i');
let keypadIndex = 0;

function pulseLoginKeypad() {
    if (!keypadKeys.length) return;
    keypadKeys.forEach((key) => key.classList.remove('is-active'));
    keypadKeys[keypadIndex % keypadKeys.length].classList.add('is-active');
    keypadIndex++;
    loginLed?.classList.add('is-pulsing');
    window.setTimeout(() => {
        keypadKeys.forEach((key) => key.classList.remove('is-active'));
        loginLed?.classList.remove('is-pulsing');
    }, 140);
}

function clearLoginValidation(input) {
    input?.closest('.login-form__field')?.classList.remove('has-error');
    input?.removeAttribute('aria-invalid');
    input?.closest('.login-form__field')?.querySelector('.login-inline-error')?.remove();
}

function showLoginValidation(input, message) {
    if (!input) return;
    const field = input.closest('.login-form__field');
    if (!field) return;
    field.classList.remove('has-error');
    void field.offsetWidth;
    field.classList.add('has-error');
    input.setAttribute('aria-invalid', 'true');
    let inlineError = field.querySelector('.login-inline-error');
    if (!inlineError) {
        inlineError = document.createElement('p');
        inlineError.className = 'login-inline-error';
        inlineError.setAttribute('role', 'alert');
        inlineError.setAttribute('aria-live', 'polite');
        field.append(inlineError);
    }
    inlineError.textContent = message;
}

[usernameInput, passwordInput].forEach((input) => {
    input?.addEventListener('focus', () => {
        input.closest('.login-input')?.classList.add('is-focused');
        loginLed?.classList.add('is-focused');
    });

    usernameInput?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            if (!passwordInput?.value) {
                passwordInput?.focus();
            } else {
                loginForm?.requestSubmit();
            }
        }
    });
    input?.addEventListener('blur', () => {
        input.closest('.login-input')?.classList.remove('is-focused');
        loginLed?.classList.remove('is-focused');
        if (input.value) clearLoginValidation(input);
    });
    input?.addEventListener('input', () => {
        pulseLoginKeypad();
        if (input.value) clearLoginValidation(input);
        if (!usernameInput?.value && !passwordInput?.value) {
            keypadKeys.forEach((key) => key.classList.remove('is-active'));
        }
    });
});

passwordInput?.addEventListener('keydown', (event) => {
    if (event.getModifierState?.('CapsLock')) {
        let badge = document.querySelector('.caps-lock-badge');
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'caps-lock-badge';
            badge.setAttribute('role', 'status');
            badge.textContent = 'Caps Lock aktif';
            document.querySelector('[data-login-screen]')?.append(badge);
        }
        badge.hidden = false;
    }
});

passwordInput?.addEventListener('keyup', (event) => {
    const badge = document.querySelector('.caps-lock-badge');
    if (badge && event.getModifierState && !event.getModifierState('CapsLock')) {
        badge.hidden = true;
    }
});

function transitionAfterLogin(destination) {
    navigateWithPageLoading(new URL(destination, window.location.href));
}

loginForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (loginForm.dataset.submitting === 'true') return;
    let firstInvalid = null;
    if (!usernameInput?.value.trim()) {
        showLoginValidation(usernameInput, 'Nama pengguna wajib diisi.');
        firstInvalid ??= usernameInput;
    }
    if (!passwordInput?.value) {
        showLoginValidation(passwordInput, 'Password wajib diisi.');
        firstInvalid ??= passwordInput;
    }
    if (firstInvalid) {
        firstInvalid.focus();
        return;
    }
    loginForm.dataset.submitting = 'true';
    const submit = loginForm.querySelector('[type="submit"]');
    setButtonLoading(submit, 'MEMPROSES...');
    try {
        const response = await fetch(loginForm.action, {
            method: 'POST',
            body: new FormData(loginForm),
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            redirect: 'follow',
        });
        const url = new URL(response.url);
        if (url.pathname === '/login' || response.redirected && url.pathname === '/login') {
            let message = 'Username atau password tidak sesuai.';
            if (typeof response.text === 'function') {
                try {
                    const html = await response.clone().text();
                    const parsed = new DOMParser().parseFromString(html, 'text/html');
                    message = parsed.querySelector('.login-error')?.textContent?.trim() || message;
                } catch (_) {}
            }
            clearButtonLoading(submit);
            loginForm.dataset.submitting = 'false';
            const vending = document.querySelector('.vending-login');
            vending?.classList.remove('is-shaking');
            void vending?.offsetWidth;
            vending?.classList.add('is-shaking');
            window.setTimeout(() => vending?.classList.remove('is-shaking'), reduceMotion.matches ? 20 : 420);
            showToast(message, 'error');
            return;
        }
        transitionAfterLogin(url.href);
    } catch (error) {
        clearButtonLoading(submit);
        loginForm.dataset.submitting = 'false';
        const vending = document.querySelector('.vending-login');
        vending?.classList.remove('is-shaking');
        void vending?.offsetWidth;
        vending?.classList.add('is-shaking');
        window.setTimeout(() => vending?.classList.remove('is-shaking'), reduceMotion.matches ? 20 : 420);
        showToast('Username atau password tidak sesuai.', 'error');
    }
});

const logoutForm = document.querySelector('.sidebar__account form');
logoutForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = logoutForm.querySelector('button');
    if (button?.dataset.loading === 'true') return;
    const originalLabel = button?.getAttribute('aria-label');
    if (button) {
        setButtonLoading(button, 'Sedang keluar');
        button.setAttribute('aria-label', 'Sedang keluar');
    }
    try {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        const response = await fetch(logoutForm.action, {
            method: 'POST',
            body: new FormData(logoutForm),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
        });
        if (!response.ok) throw new Error('Logout gagal');
        navigateWithPageLoading(new URL('/login', window.location.href));
    } catch (error) {
        clearButtonLoading(button);
        if (originalLabel) button?.setAttribute('aria-label', originalLabel);
        showToast('Gagal keluar. Coba lagi.', 'error', 'Coba lagi', () => logoutForm.requestSubmit());
    }
});

window.addEventListener('offline', () => showToast('Koneksi terputus. Periksa jaringan Anda.', 'error'));
window.addEventListener('online', () => showToast('Koneksi kembali tersedia.', 'success'));

export function positionPopover(trigger, panel) {
    if (!trigger || !panel) return;
    panel.style.position = 'fixed';
    panel.style.zIndex = '20';
    document.body.append(panel);
    panel.hidden = false;
    const rect = trigger.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();
    const margin = 12;
    let left = rect.right - panelRect.width;
    left = Math.max(margin, Math.min(left, window.innerWidth - panelRect.width - margin));
    let top = rect.bottom + 8;
    if (top + panelRect.height > window.innerHeight - margin) {
        top = Math.max(margin, rect.top - panelRect.height - 8);
    }
    panel.style.left = `${left}px`;
    panel.style.top = `${top}px`;
    panel.style.right = 'auto';
}

window.addEventListener('pageshow', () => {
    document.querySelector('.page-title')?.setAttribute('tabindex', '-1');
});

const sidebar = document.querySelector('#operator-sidebar');
const sidebarOpen = document.querySelector('[data-sidebar-open]');
const sidebarCloseButtons = document.querySelectorAll('[data-sidebar-close]');
const isSidebarDrawer = () => window.matchMedia('(max-width: 1023px)').matches;
const sidebarFocusables = () => [...sidebar.querySelectorAll('a[href], button:not(:disabled), [tabindex]:not([tabindex="-1"])')]
    .filter((element) => !element.hasAttribute('hidden'));

const syncSidebarInert = (open = false) => {
    const isDrawer = isSidebarDrawer();
    sidebar.inert = isDrawer && !open;
    if (isDrawer) {
        sidebar.setAttribute('aria-hidden', String(!open));
    } else {
        sidebar.removeAttribute('aria-hidden');
    }
};

const setSidebar = (open, restoreFocus = true) => {
    if (!sidebar) return;
    const wasOpen = document.body.classList.contains('sidebar-open');
    if (!open && !wasOpen) {
        syncSidebarInert();
        sidebarOpen?.setAttribute('aria-expanded', 'false');
        return;
    }

    document.body.classList.toggle('sidebar-open', open);
    sidebarOpen?.setAttribute('aria-expanded', String(open));
    syncSidebarInert(open);
    if (open) {
        sidebarFocusables()[0]?.focus();
    } else if (restoreFocus && isSidebarDrawer()) {
        sidebarOpen?.focus();
    }
};

if (sidebar) {
    setSidebar(false, false);
    sidebarOpen?.addEventListener('click', () => setSidebar(true));
    sidebarCloseButtons.forEach((button) => button.addEventListener('click', () => setSidebar(false)));
    document.addEventListener('keydown', (event) => {
        if (!document.body.classList.contains('sidebar-open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setSidebar(false);
            return;
        }
        if (event.key !== 'Tab') return;

        const focusables = sidebarFocusables();
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (!first || !last) return;
        if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });
    document.querySelectorAll('.sidebar__item').forEach((link) => {
        link.addEventListener('click', () => setSidebar(false));
    });
    window.addEventListener('operator:page-transition-start', () => setSidebar(false, false));
    window.addEventListener('resize', () => {
        if (!isSidebarDrawer()) {
            setSidebar(false, false);
        } else {
            syncSidebarInert(document.body.classList.contains('sidebar-open'));
        }
    });
}
