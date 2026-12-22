const transitionAnimations = Promise.all([
    import('gsap'),
    import('motion'),
]);
transitionAnimations.catch((error) => {
    console.error('Could not preload page transition animations.', error);
});
const prefetchedUrls = new Set();
const transitionDestinationKey = 'saji:page-transition-destination';
const loadingScreen = document.querySelector('[data-page-loading]');
const pageContent = document.querySelector('.operator-content');
const enterGate = document.querySelector('[data-page-enter-gate]');
const motionStyles = getComputedStyle(document.documentElement);
const toSeconds = (token, fallback) => (Number.parseFloat(motionStyles.getPropertyValue(token)) || fallback) / 1000;
const pageDuration = toSeconds('--motion-page-duration', 250);
const dropdownDuration = toSeconds('--motion-dropdown-duration', 200);
const motionRise = Number.parseFloat(motionStyles.getPropertyValue('--motion-rise')) || 4;
const minimumLoadingDuration = Number.parseFloat(motionStyles.getPropertyValue('--motion-loading-min-duration')) || 180;
let uiReady = false;
let pageShowHandled = false;
let gateReleaseStarted = false;
let gateSafetyTimer = null;

const releaseEnterGate = () => {
    if (!enterGate || gateReleaseStarted) {
        return;
    }

    gateReleaseStarted = true;
    if (gateSafetyTimer !== null) {
        window.clearTimeout(gateSafetyTimer);
        gateSafetyTimer = null;
    }
    enterGate.classList.add('is-releasing');
    window.setTimeout(() => {
        enterGate.removeAttribute('data-page-enter-gate');
        enterGate.classList.remove('is-releasing');
    }, 160);
};

const releaseEnterGateWhenReady = () => {
    if (!uiReady || !pageShowHandled) {
        return;
    }

    window.requestAnimationFrame(() => {
        window.requestAnimationFrame(releaseEnterGate);
    });
};

window.addEventListener('operator:ui-ready', () => {
    uiReady = true;
    releaseEnterGateWhenReady();
}, { once: true });

gateSafetyTimer = window.setTimeout(releaseEnterGate, 1200);

function getMotionTargets() {
    const children = Array.from(pageContent.children).filter((child) => child !== loadingScreen);
    return children.length ? children : [pageContent];
}

function getInternalDestination(anchor) {
    if (anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) {
        return null;
    }

    const destination = new URL(anchor.href, window.location.href);

    if (!['http:', 'https:'].includes(destination.protocol) || destination.origin !== window.location.origin) {
        return null;
    }

    return destination;
}

function isHeavyDestination(destination) {
    return destination.pathname === '/dashboard'
        || destination.pathname.startsWith('/dashboard/')
        || destination.pathname === '/alerts'
        || destination.pathname.startsWith('/alerts/');
}

function prefetchDestination(anchor) {
    const destination = getInternalDestination(anchor);

    if (!destination || destination.pathname === window.location.pathname && destination.search === window.location.search) {
        return;
    }

    if (isHeavyDestination(destination)) {
        return;
    }

    if (prefetchedUrls.has(destination.href)) {
        return;
    }

    prefetchedUrls.add(destination.href);
    const prefetchLink = document.createElement('link');
    prefetchLink.rel = 'prefetch';
    prefetchLink.as = 'document';
    prefetchLink.href = destination.href;
    document.head.append(prefetchLink);
}

document.addEventListener('pointerover', (event) => {
    if (event.pointerType === 'touch' || !(event.target instanceof Element)) {
        return;
    }

    const anchor = event.target.closest('a[href]');

    if (anchor && !anchor.contains(event.relatedTarget)) {
        prefetchDestination(anchor);
    }
});

document.addEventListener('focusin', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const anchor = event.target.closest('a[href]');

    if (anchor) {
        prefetchDestination(anchor);
    }
});

document.addEventListener('click', (event) => {
    if (
        !loadingScreen
        || !pageContent
        || event.defaultPrevented
        || event.button !== 0
        || event.metaKey
        || event.ctrlKey
        || event.shiftKey
        || event.altKey
        || !(event.target instanceof Element)
    ) {
        return;
    }

    const anchor = event.target.closest('a[href]');

    if (!anchor || anchor.hasAttribute('data-no-page-loading')) {
        return;
    }

    const destination = getInternalDestination(anchor);

    if (!destination || destination.href === window.location.href) {
        return;
    }

    if (
        destination.pathname === window.location.pathname
        && destination.search === window.location.search
        && destination.hash
    ) {
        return;
    }

    event.preventDefault();
    let navigationStarted = false;
    let fallbackTimer = null;
    const navigateOnce = () => {
        if (navigationStarted) {
            return;
        }

        navigationStarted = true;
        if (fallbackTimer !== null) {
            window.clearTimeout(fallbackTimer);
            fallbackTimer = null;
        }
        window.location.assign(destination.href);
    };

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        navigateOnce();
        return;
    }

    try {
        window.sessionStorage.setItem(transitionDestinationKey, destination.href);
    } catch (error) {
        console.error('Could not retain the loading skeleton for the destination page.', error);
    }
    pageContent.setAttribute('aria-busy', 'true');
    window.dispatchEvent(new Event('operator:page-transition-start'));
    document.documentElement.classList.add('page-scroll-locked');
    window.scrollTo(0, 0);
    const skeletonShownAt = performance.now();
    loadingScreen.hidden = false;
    loadingScreen.setAttribute('aria-hidden', 'false');
    fallbackTimer = window.setTimeout(navigateOnce, 180);
    transitionAnimations.then(([{ default: gsap }, { animate }]) => {
        if (navigationStarted) {
            return;
        }

        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        animate(loadingScreen, { opacity: [0, 1] }, {
            duration: reduced ? toSeconds('--motion-reduced-duration', 120) : dropdownDuration,
            ease: 'easeOut',
        });
        gsap.to(getMotionTargets(), {
            opacity: 0,
            y: reduced ? 0 : -motionRise * 2,
            duration: reduced ? toSeconds('--motion-reduced-duration', 120) : pageDuration,
            ease: 'power1.in',
            onComplete: () => {
                if (navigationStarted) {
                    return;
                }

                const visibleDuration = performance.now() - skeletonShownAt;
                window.setTimeout(navigateOnce, Math.max(0, minimumLoadingDuration - visibleDuration));
            },
        });
    }).catch((error) => {
        console.error('Page transition failed; navigating without animation.', error);
        navigateOnce();
    });
});

function handlePageShow() {
    if (!loadingScreen || !pageContent) {
        return;
    }

    try {
        const pendingDestination = window.sessionStorage.getItem(transitionDestinationKey);
        if (pendingDestination) {
            window.sessionStorage.removeItem(transitionDestinationKey);
        }
    } catch (error) {
        console.error('Could not restore the loading skeleton state.', error);
    }

    loadingScreen.hidden = true;
    loadingScreen.setAttribute('aria-hidden', 'true');
    pageContent.removeAttribute('aria-busy');
    document.documentElement.classList.remove('page-scroll-locked');
    window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    pageShowHandled = true;
    releaseEnterGateWhenReady();
}

window.addEventListener('pageshow', handlePageShow);

