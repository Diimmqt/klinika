export function initLandingPage() {
    if (!document.body || document.body.dataset.page !== 'landing') {
        return;
    }

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 1. Mobile navigation drawer
    const mobileToggle = document.getElementById('landing-mobile-toggle');
    const mobileMenu = document.getElementById('landing-mobile-menu');
    const iconOpen = document.getElementById('landing-icon-open');
    const iconClose = document.getElementById('landing-icon-close');

    const setMenuOpen = (isOpen) => {
        if (!mobileToggle || !mobileMenu) return;
        mobileToggle.setAttribute('aria-expanded', String(isOpen));
        mobileMenu.classList.toggle('hidden', !isOpen);
        if (iconOpen && iconClose) {
            iconOpen.classList.toggle('hidden', isOpen);
            iconClose.classList.toggle('hidden', !isOpen);
        }
    };

    if (mobileToggle && mobileMenu) {
        mobileToggle.addEventListener('click', () => {
            const nextState = mobileToggle.getAttribute('aria-expanded') !== 'true';
            setMenuOpen(nextState);
        });

        mobileMenu.querySelectorAll('a[href^="#"]').forEach((link) => {
            link.addEventListener('click', () => setMenuOpen(false));
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && mobileToggle.getAttribute('aria-expanded') === 'true') {
                setMenuOpen(false);
                mobileToggle.focus();
            }
        });
    }

    // 2. Sticky navbar elevation, reading progress bar & active section tracking (60fps rAF)
    const navbar = document.getElementById('landing-navbar');
    const scrollProgress = document.getElementById('landing-scroll-progress');
    const navLinks = Array.from(document.querySelectorAll('[data-nav-link]'));
    const trackedSections = navLinks
        .map((link) => {
            const id = link.getAttribute('href')?.replace('#', '');
            const el = id ? document.getElementById(id) : null;
            return el ? { link, el } : null;
        })
        .filter(Boolean);

    let scrollRafPending = false;
    const updateNavbarScrollState = () => {
        scrollRafPending = false;

        if (navbar) {
            const scrolled = window.scrollY > 12;
            navbar.classList.toggle('shadow-[0_6px_28px_rgba(16,61,64,0.07)]', scrolled);
            navbar.classList.toggle('bg-white/95', scrolled);
            navbar.classList.toggle('bg-white', !scrolled);
        }

        if (scrollProgress) {
            const maxScroll = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            const ratio = Math.min(1, Math.max(0, window.scrollY / maxScroll));
            scrollProgress.style.transform = `scaleX(${ratio.toFixed(4)})`;
        }

        if (trackedSections.length === 0) return;
        const scrollPosition = window.scrollY + 135;
        let activeEntry = trackedSections[0];

        for (const entry of trackedSections) {
            if (entry.el.offsetTop <= scrollPosition) {
                activeEntry = entry;
            }
        }

        navLinks.forEach((link) => {
            const isActive = link === activeEntry.link;
            link.classList.toggle('text-[#087F83]', isActive);
            link.classList.toggle('text-[#182B35]', !isActive);
            if (isActive) {
                link.setAttribute('aria-current', 'location');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    };

    window.addEventListener(
        'scroll',
        () => {
            if (!scrollRafPending) {
                scrollRafPending = true;
                window.requestAnimationFrame(updateNavbarScrollState);
            }
        },
        { passive: true }
    );
    updateNavbarScrollState();

    // 3. Interactive Dashboard Preview role tabs
    const previewTabs = Array.from(document.querySelectorAll('[data-preview-tab]'));
    const previewPanels = Array.from(document.querySelectorAll('[data-preview-panel]'));
    const previewBreadcrumb = document.getElementById('preview-browser-label');

    const activatePreviewTab = (targetKey, focusTab = false) => {
        previewTabs.forEach((tab) => {
            const isSelected = tab.dataset.previewTab === targetKey;
            tab.setAttribute('aria-selected', String(isSelected));
            tab.setAttribute('tabindex', isSelected ? '0' : '-1');

            tab.classList.toggle('bg-[#087F83]', isSelected);
            tab.classList.toggle('text-white', isSelected);
            tab.classList.toggle('border-[#087F83]', isSelected);
            tab.classList.toggle('shadow-sm', isSelected);

            tab.classList.toggle('bg-white', !isSelected);
            tab.classList.toggle('text-[#182B35]', !isSelected);
            tab.classList.toggle('border-[#DDE8E8]', !isSelected);

            if (isSelected && previewBreadcrumb && tab.dataset.browserTitle) {
                previewBreadcrumb.textContent = tab.dataset.browserTitle;
            }
            if (isSelected && focusTab) {
                tab.focus();
            }
        });

        previewPanels.forEach((panel) => {
            const isMatch = panel.dataset.previewPanel === targetKey;
            panel.classList.toggle('hidden', !isMatch);
            if (isMatch && !prefersReducedMotion) {
                panel.classList.remove('landing-tab-panel');
                void panel.offsetWidth;
                panel.classList.add('landing-tab-panel');
            }
        });
    };

    previewTabs.forEach((tab, index) => {
        tab.addEventListener('click', () => {
            activatePreviewTab(tab.dataset.previewTab);
        });

        tab.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                event.preventDefault();
                const delta = event.key === 'ArrowRight' ? 1 : -1;
                const nextIndex = (index + delta + previewTabs.length) % previewTabs.length;
                activatePreviewTab(previewTabs[nextIndex].dataset.previewTab, true);
            }
        });
    });

    // 4. Accessible FAQ accordion
    const faqButtons = Array.from(document.querySelectorAll('[data-faq-trigger]'));

    faqButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.getAttribute('aria-controls');
            const panel = targetId ? document.getElementById(targetId) : null;
            const icon = button.querySelector('[data-faq-chevron]');
            const item = button.closest('[data-faq-item]');
            if (!panel) return;

            const isCurrentlyOpen = button.getAttribute('aria-expanded') === 'true';
            const nextOpen = !isCurrentlyOpen;

            button.setAttribute('aria-expanded', String(nextOpen));
            panel.setAttribute('data-open', String(nextOpen));
            if (icon) {
                icon.classList.toggle('rotate-180', nextOpen);
            }
            if (item) {
                item.classList.toggle('bg-[#F3F9F8]/60', nextOpen);
            }
        });
    });

    // 5. Scroll reveal via IntersectionObserver + hover delay cleanup (is-settled)
    const revealNodes = Array.from(document.querySelectorAll('[data-reveal]'));
    if (prefersReducedMotion || !('IntersectionObserver' in window)) {
        revealNodes.forEach((node) => {
            node.classList.add('is-visible', 'is-settled');
        });
    } else {
        const observer = new IntersectionObserver(
            (entries, obs) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        const target = entry.target;
                        target.classList.add('is-visible');
                        const rawDelay = target.style.getPropertyValue('--reveal-delay') || '0ms';
                        const delayMs = parseInt(rawDelay, 10) || 0;
                        window.setTimeout(() => {
                            target.classList.add('is-settled');
                        }, delayMs + 760);
                        obs.unobserve(target);
                    }
                });
            },
            { threshold: 0.1, rootMargin: '0px 0px -32px 0px' }
        );

        revealNodes.forEach((node) => observer.observe(node));
    }

    // 6. Care journey connecting rail animation
    const journeyTrack = document.querySelector('[data-journey-track]');
    if (journeyTrack) {
        if (prefersReducedMotion || !('IntersectionObserver' in window)) {
            journeyTrack.classList.add('is-visible');
        } else {
            const journeyObserver = new IntersectionObserver(
                (entries, obs) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting) {
                            journeyTrack.classList.add('is-visible');
                            obs.unobserve(entry.target);
                        }
                    });
                },
                { threshold: 0.15, rootMargin: '0px 0px -30px 0px' }
            );
            journeyObserver.observe(journeyTrack);
        }
    }

    // 7. Staggered scroll choreography & click-to-preview for role cards
    const roleGrid = document.querySelector('[data-role-reveal-group]');
    if (roleGrid) {
        if (prefersReducedMotion || !('IntersectionObserver' in window)) {
            roleGrid.classList.add('is-revealed', 'is-settled');
        } else {
            const roleObserver = new IntersectionObserver(
                (entries, obs) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting) {
                            roleGrid.classList.add('is-revealed');
                            window.setTimeout(() => {
                                roleGrid.classList.add('is-settled');
                            }, 1250);
                            obs.unobserve(entry.target);
                        }
                    });
                },
                { threshold: 0.14, rootMargin: '0px 0px -36px 0px' }
            );
            roleObserver.observe(roleGrid);
        }

        roleGrid.querySelectorAll('[data-role-card]').forEach((card) => {
            card.addEventListener('click', () => {
                const previewTab = card.dataset.rolePreviewTab;
                if (previewTab) {
                    activatePreviewTab(previewTab);
                    document.getElementById('preview-dashboard')?.scrollIntoView({
                        behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    });
                } else {
                    document.getElementById('alur-layanan')?.scrollIntoView({
                        behavior: prefersReducedMotion ? 'auto' : 'smooth',
                    });
                }
            });
        });
    }
}
