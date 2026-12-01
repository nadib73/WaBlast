import gsap from 'gsap';
import { animate, press } from 'motion';
import Lenis from 'lenis';

const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function initSmoothScroll() {
    if (prefersReducedMotion) {
        return null;
    }

    const lenis = new Lenis({
        duration: 0.85,
        smoothWheel: true,
        wheelMultiplier: 1,
        touchMultiplier: 1.4,
    });

    gsap.ticker.add((time) => {
        lenis.raf(time * 1000);
    });
    gsap.ticker.lagSmoothing(0);

    return lenis;
}

function initSidebarControls() {
    const collapseBtn = document.getElementById('railCollapseBtn');
    const mobileBtn = document.getElementById('mobileMenuBtn');
    const backdrop = document.getElementById('sidebarBackdrop');

    collapseBtn?.addEventListener('click', () => {
        const collapsed = document.body.classList.toggle('wb-rail-collapsed');
        try {
            localStorage.setItem('wb_rail_collapsed', collapsed ? '1' : '0');
        } catch {
            // ignore storage errors
        }
    });

    mobileBtn?.addEventListener('click', () => {
        document.body.classList.toggle('wb-mobile-open');
    });

    backdrop?.addEventListener('click', () => {
        document.body.classList.remove('wb-mobile-open');
    });
}

function initSubtlePageMotion() {
    if (prefersReducedMotion) {
        return;
    }

    const workspaceItems = document.querySelectorAll('[data-gsap="header"], [data-gsap="card"]');
    if (workspaceItems.length) {
        gsap.from(workspaceItems, {
            y: 8,
            opacity: 0,
            duration: 0.32,
            stagger: 0.035,
            ease: 'power2.out',
            clearProps: 'transform,opacity',
        });
    }

    document.querySelectorAll('[data-count]').forEach((el) => {
        const target = Number(el.getAttribute('data-count') || '0');
        if (!Number.isFinite(target) || target <= 0) {
            return;
        }

        const state = { val: 0 };
        gsap.to(state, {
            val: target,
            duration: 0.65,
            ease: 'power2.out',
            onUpdate: () => {
                el.textContent = Math.round(state.val).toLocaleString('id-ID');
            },
        });
    });

    const buttons = document.querySelectorAll('.btn, .wb-new-blast-btn');
    if (buttons.length) {
        press(buttons, (element) => {
            animate(element, { scale: 0.985 }, { duration: 0.08 });
            return () => {
                animate(element, { scale: 1 }, { duration: 0.14 });
            };
        });
    }
}

window.waBlastUI = {
    gsap,
    animate,
    pulseElement(el) {
        if (!el || prefersReducedMotion) {
            return;
        }
        animate(el, { scale: [1, 1.07, 1] }, { duration: 0.24, easing: 'ease-out' });
    },
    animateLogLine(el) {
        if (!el || prefersReducedMotion) {
            return;
        }
        gsap.from(el, { y: -6, opacity: 0, duration: 0.2, ease: 'power2.out' });
    },
};

document.addEventListener('DOMContentLoaded', () => {
    window.lenis = initSmoothScroll();
    initSidebarControls();
    initSubtlePageMotion();
});
