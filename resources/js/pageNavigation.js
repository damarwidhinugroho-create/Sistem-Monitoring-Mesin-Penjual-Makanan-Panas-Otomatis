import gsap from 'gsap';
import { animate } from 'motion';

const prefetchedUrls = new Set();
const loadingScreen = document.querySelector('[data-page-loading]');
const pageContent = document.querySelector('.operator-content, .guest-layout');
const motionStyles = getComputedStyle(document.documentElement);
const toSeconds = (token, fallback) => (Number.parseFloat(motionStyles.getPropertyValue(token)) || fallback) / 1000;
const pageDuration = toSeconds('--motion-page-duration', 250);
const enterDuration = toSeconds('--motion-enter-duration', 500);
const dropdownDuration = toSeconds('--motion-dropdown-duration', 200);
const motionRise = Number.parseFloat(motionStyles.getPropertyValue('--motion-rise')) || 4;
const minimumLoadingDuration = Number.parseFloat(motionStyles.getPropertyValue('--motion-loading-min-duration')) || 180;
let navigationStarted = false;

function getMotionTargets() {
    const children = Array.from(pageContent.children).filter((child) => child !== loadingScreen && child.tagName !== 'SCRIPT');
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

export function navigateWithPageLoading(destination) {
    if (!(destination instanceof URL) || destination.origin !== window.location.origin) {
        throw new TypeError('Page navigation requires a same-origin URL.');
    }

    if (navigationStarted) return;
    if (!loadingScreen || !pageContent) {
        window.location.assign(destination.href);
        return;
    }

    navigationStarted = true;
    pageContent.setAttribute('aria-busy', 'true');
    window.dispatchEvent(new Event('operator:page-transition-start'));
    document.documentElement.classList.add('page-scroll-locked');
    window.scrollTo(0, 0);
    const skeletonShownAt = performance.now();
    loadingScreen.hidden = false;
    loadingScreen.setAttribute('aria-hidden', 'false');
    animate(loadingScreen, { opacity: [0, 1] }, {
        duration: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? toSeconds('--motion-reduced-duration', 120) : dropdownDuration,
        ease: 'easeOut',
    });

    const navigate = () => {
        const visibleDuration = performance.now() - skeletonShownAt;
        window.setTimeout(() => window.location.assign(destination.href), Math.max(0, minimumLoadingDuration - visibleDuration));
    };

    try {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        gsap.to(getMotionTargets(), {
            opacity: 0,
            y: reduced ? 0 : -motionRise * 2,
            duration: reduced ? toSeconds('--motion-reduced-duration', 120) : pageDuration,
            ease: 'power1.in',
            onComplete: navigate,
        });
    } catch (error) {
        console.error('Page transition failed; navigating without animation.', error);
        navigate();
    }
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
        event.defaultPrevented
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
    navigateWithPageLoading(destination);
});

window.addEventListener('pageshow', () => {
    if (!loadingScreen || !pageContent) {
        return;
    }

    loadingScreen.hidden = true;
    loadingScreen.setAttribute('aria-hidden', 'true');
    pageContent.removeAttribute('aria-busy');
    document.documentElement.classList.remove('page-scroll-locked');
    navigationStarted = false;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    getMotionTargets().forEach((target) => {
        animate(target, {
            opacity: [0, 1],
            y: reduced ? [0, 0] : [motionRise * 2.5, 0],
        }, {
            duration: reduced ? toSeconds('--motion-reduced-duration', 120) : enterDuration,
            ease: 'easeOut',
        });
    });
});

