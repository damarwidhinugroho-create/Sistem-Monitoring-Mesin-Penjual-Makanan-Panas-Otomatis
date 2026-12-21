const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const motionStyles = getComputedStyle(document.documentElement);
const durationInSeconds = (token, fallback) => (Number.parseFloat(motionStyles.getPropertyValue(token)) || fallback) / 1000;
const enterDuration = durationInSeconds('--motion-enter-duration', 500);
const reducedDuration = durationInSeconds('--motion-reduced-duration', 120);
const loginLayout = document.querySelector('.guest-layout');

const announceUiReady = () => {
    window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => {
            window.dispatchEvent(new Event('operator:ui-ready'));
        });
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', announceUiReady, { once: true });
} else {
    announceUiReady();
}

if (loginLayout) {
    const gsapPromise = import('gsap');
    const loginTransition = document.querySelector('[data-login-transition]');
    const navigateToDestination = (destination) => {
        if (loginTransition) {
            loginLayout.inert = true;
            loginLayout.setAttribute('aria-hidden', 'true');
            loginTransition.hidden = false;
            loginTransition.removeAttribute('aria-hidden');
        }

        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => window.location.assign(destination));
        });
    };

    window.addEventListener('pageshow', () => {
        loginLayout.style.removeProperty('opacity');
        loginLayout.style.removeProperty('transform');
    });

    window.addEventListener('saji:login-success', async (event) => {
        const destination = event.detail?.destination;
        if (!destination) return;

        event.preventDefault();
        try {
            const { default: gsap } = await gsapPromise;
            gsap.to(loginLayout, {
                y: reducedMotion ? 0 : -window.innerHeight,
                opacity: 0,
                duration: reducedMotion ? reducedDuration : enterDuration,
                ease: 'power2.inOut',
                onComplete: () => navigateToDestination(destination),
            });
        } catch (error) {
            console.error('Login transition failed; navigating without animation.', error);
            navigateToDestination(destination);
        }
    });
}

if (!reducedMotion && document.querySelector('.operator-layout')) {
    Promise.all([
        import('lenis'),
        import('lenis/dist/lenis.css'),
    ]).then(([{ default: Lenis }]) => {
        const lenis = new Lenis({ autoRaf: true });
        window.addEventListener('operator:page-transition-start', () => lenis.stop());
        window.addEventListener('pageshow', () => lenis.start());
    }).catch((error) => {
        console.error('Could not initialize smooth scrolling.', error);
    });
}

const headings = document.querySelectorAll('.operator-content h2, .operator-content h3');

if (headings.length > 0) {
    import('motion').then(({ animate, inView }) => {
        headings.forEach((heading) => {
            inView(heading, (element) => {
                animate(element, {
                    opacity: [0, 1],
                    y: reducedMotion ? [0, 0] : [8, 0],
                }, {
                    duration: reducedMotion ? reducedDuration : enterDuration,
                    ease: 'easeOut',
                });
            }, { once: true });
        });
    }).catch((error) => {
        console.error('Could not initialize heading motion.', error);
    });
}

