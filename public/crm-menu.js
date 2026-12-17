(function () {
    'use strict';

    const menu = document.getElementById('crm-menu');
    const toggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('crm-nav-backdrop');
    const subPanel = document.getElementById('crm-submenu');
    const subToggle = document.getElementById('crm-submenu-pin');
    const rail = document.getElementById('crm-rail');

    if (!menu) return;

    const mobileQuery = window.matchMedia('(max-width: 1023px)');
    const activeGroup = menu.dataset.activeGroup || '';
    const subTitle = subPanel ? subPanel.querySelector('[data-sub-title]') : null;
    const groupTitles = { sales: 'فروش', activity: 'فعالیت‌ها', bi: 'تحلیل و هوش', settings: 'تنظیمات' };
    let subOpen = Boolean(activeGroup && subPanel);

    function setSubTitle(groupKey) {
        if (subTitle && groupTitles[groupKey]) subTitle.textContent = groupTitles[groupKey];
    }

    function isMobile() {
        return mobileQuery.matches;
    }

    function openMobileMenu() {
        menu.classList.add('is-open');
        if (backdrop) backdrop.hidden = false;
        if (toggle) toggle.setAttribute('aria-expanded', 'true');
        document.body.classList.add('crm-nav-lock');
    }

    function closeMobileMenu() {
        menu.classList.remove('is-open');
        menu.classList.remove('is-mobile-sub');
        if (backdrop) backdrop.hidden = true;
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('crm-nav-lock');
    }

    function openDesktopSub(groupKey) {
        if (!subPanel || isMobile()) return;
        const panels = subPanel.querySelectorAll('[data-sub-group]');
        let matched = false;

        panels.forEach((panel) => {
            const isMatch = panel.dataset.subGroup === groupKey;
            panel.hidden = !isMatch;
            if (isMatch) matched = true;
        });

        if (!matched) {
            closeDesktopSub();
            return;
        }

        subPanel.hidden = false;
        document.body.classList.add('crm-sub-open');
        subOpen = true;
        setSubTitle(groupKey);

        menu.querySelectorAll('[data-rail-group]').forEach((btn) => {
            btn.setAttribute('aria-expanded', btn.dataset.railGroup === groupKey ? 'true' : 'false');
        });
    }

    function closeDesktopSub() {
        if (!subPanel) return;
        subPanel.hidden = true;
        document.body.classList.remove('crm-sub-open');
        subOpen = false;
        menu.querySelectorAll('[data-rail-group]').forEach((btn) => {
            btn.setAttribute('aria-expanded', 'false');
        });
    }

    if (toggle) {
        toggle.addEventListener('click', () => {
            if (menu.classList.contains('is-open')) closeMobileMenu();
            else openMobileMenu();
        });
    }

    if (backdrop) {
        backdrop.addEventListener('click', closeMobileMenu);
    }

    menu.querySelectorAll('[data-rail-group]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const groupKey = btn.dataset.railGroup;
            if (isMobile()) {
                menu.querySelectorAll('[data-sub-group]').forEach((panel) => {
                    panel.hidden = panel.dataset.subGroup !== groupKey;
                });
                menu.classList.add('is-mobile-sub');
                return;
            }

            if (subOpen && subPanel && subPanel.dataset.currentGroup === groupKey) {
                closeDesktopSub();
            } else {
                if (subPanel) subPanel.dataset.currentGroup = groupKey;
                openDesktopSub(groupKey);
            }
        });
    });

    menu.querySelectorAll('[data-mobile-back]').forEach((btn) => {
        btn.addEventListener('click', () => {
            menu.classList.remove('is-mobile-sub');
        });
    });

    const closeBtn = subPanel ? subPanel.querySelector('.crm-submenu-close') : null;
    if (closeBtn) {
        closeBtn.addEventListener('click', () => {
            closeDesktopSub();
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (isMobile()) closeMobileMenu();
            else if (subOpen) closeDesktopSub();
        }
    });

    mobileQuery.addEventListener('change', () => {
        closeMobileMenu();
        if (!isMobile() && activeGroup) {
            if (subPanel) subPanel.dataset.currentGroup = activeGroup;
            openDesktopSub(activeGroup);
        }
    });

    if (!isMobile() && activeGroup && subPanel) {
        subPanel.dataset.currentGroup = activeGroup;
        openDesktopSub(activeGroup);
    }

    if (rail) {
        rail.querySelectorAll('a[href]').forEach((link) => {
            link.addEventListener('click', () => {
                if (isMobile()) closeMobileMenu();
            });
        });
    }
})();
