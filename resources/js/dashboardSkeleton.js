function initializeDashboardSkeleton() {
    const stage = document.querySelector('[data-dashboard-stage]');
    const content = document.querySelector('[data-dashboard-content]');
    const skeleton = document.querySelector('[data-dashboard-skeleton]');
    const status = document.querySelector('[data-dashboard-status]');

    if (!stage || !content || !skeleton || stage.dataset.dashboardFallback === 'true') {
        return;
    }

    const minimumDuration = 180;
    let skeletonShownAt = 0;
    let dataReady = false;
    let finished = false;
    let finishTimer;

    stage.setAttribute('aria-busy', 'true');
    stage.dataset.dashboardControllerReady = 'true';
    skeleton.hidden = true;
    if (status) status.hidden = true;

    const finish = () => {
        if (finished) return;
        finished = true;
        window.clearTimeout(showSkeletonTimer);
        stage.removeAttribute('aria-busy');
        stage.dataset.dashboardState = skeletonShownAt ? 'revealing' : 'ready';
        content.inert = false;
        content.removeAttribute('aria-hidden');

        if (!skeletonShownAt) {
            skeleton.hidden = true;
            if (status) status.hidden = true;
            return;
        }

        content.classList.add('dashboard-content--entering');
        window.setTimeout(() => {
            skeleton.hidden = true;
            if (status) status.hidden = true;
            stage.dataset.dashboardState = 'ready';
            content.classList.remove('dashboard-content--entering');
        }, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 120 : 250);
    };

    const finishAfterMinimumVisibility = () => {
        if (!dataReady) return;
        const visibleFor = skeletonShownAt ? performance.now() - skeletonShownAt : minimumDuration;
        finishTimer = window.setTimeout(finish, Math.max(0, minimumDuration - visibleFor));
    };

    const showSkeletonTimer = window.setTimeout(() => {
        if (dataReady) return;
        skeletonShownAt = performance.now();
        stage.dataset.dashboardState = 'loading';
        content.setAttribute('aria-hidden', 'true');
        content.inert = true;
        skeleton.hidden = false;
        if (status) status.hidden = false;
    }, 150);

    window.addEventListener('dashboard:data-ready', () => {
        dataReady = true;
        finishAfterMinimumVisibility();
    }, { once: true });

    window.addEventListener('pagehide', () => {
        window.clearTimeout(showSkeletonTimer);
        window.clearTimeout(finishTimer);
        stage.removeAttribute('aria-busy');
        stage.dataset.dashboardState = 'ready';
        content.inert = false;
        content.removeAttribute('aria-hidden');
        skeleton.hidden = true;
        if (status) status.hidden = true;
    }, { once: true });

    window.setTimeout(() => window.dispatchEvent(new Event('dashboard:data-ready')), 0);
}

initializeDashboardSkeleton();
