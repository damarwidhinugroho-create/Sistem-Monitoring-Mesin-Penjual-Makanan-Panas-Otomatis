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
const motionStyles = getComputedStyle(document.documentElement);
const toSeconds = (token, fallback) => (Number.parseFloat(motionStyles.getPropertyValue(token)) || fallback) / 1000;
const pageDuration = toSeconds('--motion-page-duration', 250);
const enterDuration = toSeconds('--motion-enter-duration', 500);
const dropdownDuration = toSeconds('--motion-dropdown-duration', 200);
const motionRise = Number.parseFloat(motionStyles.getPropertyValue('--motion-rise')) || 4;
const minimumLoadingDuration = Number.parseFloat(motionStyles.getPropertyValue('--motion-loading-min-duration')) || 180;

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

function prefetchDestination(anchor) {
    const destination = getInternalDestination(anchor);

    if (!destination || destination.pathname === window.location.pathname && destination.search === window.location.search) {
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
    transitionAnimations.then(([{ default: gsap }, { animate }]) => {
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
                const visibleDuration = performance.now() - skeletonShownAt;
                window.setTimeout(() => window.location.assign(destination.href), Math.max(0, minimumLoadingDuration - visibleDuration));
            },
        });
    }).catch((error) => {
        console.error('Page transition failed; navigating without animation.', error);
        window.location.assign(destination.href);
    });
});

function handlePageShow() {
    if (!loadingScreen || !pageContent) {
        return;
    }

    let isIncomingTransition = false;
    try {
        const pendingDestination = window.sessionStorage.getItem(transitionDestinationKey);
        isIncomingTransition = pendingDestination === window.location.href;
        if (pendingDestination) {
            window.sessionStorage.removeItem(transitionDestinationKey);
        }
    } catch (error) {
        console.error('Could not restore the loading skeleton state.', error);
    }

    loadingScreen.hidden = !isIncomingTransition;
    loadingScreen.setAttribute('aria-hidden', String(!isIncomingTransition));
    if (isIncomingTransition) {
        pageContent.setAttribute('aria-busy', 'true');
    } else {
        pageContent.removeAttribute('aria-busy');
    }
    document.documentElement.classList.remove('page-scroll-locked');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const skeletonShownAt = performance.now();
    window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    transitionAnimations.then(([, { animate }]) => {
        const animations = getMotionTargets().map((target) => animate(target, {
            opacity: [0, 1],
            y: reduced ? [0, 0] : [motionRise * 2.5, 0],
        }, {
            duration: reduced ? toSeconds('--motion-reduced-duration', 120) : enterDuration,
            ease: 'easeOut',
        }));

        if (isIncomingTransition) {
            const finishTransition = () => {
                const visibleDuration = performance.now() - skeletonShownAt;
                window.setTimeout(() => {
                    loadingScreen.hidden = true;
                    loadingScreen.setAttribute('aria-hidden', 'true');
                    pageContent.removeAttribute('aria-busy');
                }, Math.max(0, minimumLoadingDuration - visibleDuration));
            };
            Promise.all(animations.map((animation) => animation.finished))
                .then(finishTransition, finishTransition);
        }
    }).catch((error) => {
        console.error('Page entrance animation failed.', error);
        if (isIncomingTransition) {
            loadingScreen.hidden = true;
            loadingScreen.setAttribute('aria-hidden', 'true');
            pageContent.removeAttribute('aria-busy');
        }
    });
}

window.addEventListener('pageshow', handlePageShow);
handlePageShow();

