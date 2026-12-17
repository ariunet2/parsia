(function () {
    'use strict';

    const menu = document.getElementById('crm-menu');
    const nav = document.getElementById('crm-nav');
    const toggle = document.getElementById('menu-toggle');
    const backdrop = document.getElementById('crm-nav-backdrop');
    const subPanel = document.getElementById('crm-submenu');

    if (!menu || !nav) return;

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
        nav.classList.add('is-open');
        if (backdrop) backdrop.hidden = false;
        if (toggle) toggle.setAttribute('aria-expanded', 'true');
        document.body.classList.add('crm-nav-lock');

        if (subPanel) subPanel.hidden = true;
    }

    function closeMobileMenu() {
        nav.classList.remove('is-open');
        nav.classList.remove('is-mobile-sub');
        if (backdrop) backdrop.hidden = true;
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('crm-nav-lock');
    }

    function showSub(groupKey) {
        if (!subPanel) return false;
        let matched = false;

        subPanel.querySelectorAll('[data-sub-group]').forEach((panel) => {
            const isMatch = panel.dataset.subGroup === groupKey;
            panel.hidden = !isMatch;
            if (isMatch) matched = true;
        });

        if (!matched) {
            hideSub();
            return false;
        }

        subPanel.hidden = false;
        setSubTitle(groupKey);
        menu.querySelectorAll('[data-rail-group]').forEach((btn) => {
            btn.setAttribute('aria-expanded', btn.dataset.railGroup === groupKey ? 'true' : 'false');
        });

        return true;
    }

    function hideSub() {
        if (!subPanel) return;
        subPanel.hidden = true;
        menu.querySelectorAll('[data-rail-group]').forEach((btn) => {
            btn.setAttribute('aria-expanded', 'false');
        });
    }

    function openDesktopSub(groupKey) {
        if (!subPanel || isMobile()) return;
        if (!showSub(groupKey)) {
            closeDesktopSub();
            return;
        }
        document.body.classList.add('crm-sub-open');
        subOpen = true;
    }

    function closeDesktopSub() {
        hideSub();
        document.body.classList.remove('crm-sub-open');
        subOpen = false;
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
                showSub(groupKey);
                nav.classList.add('is-mobile-sub');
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
            nav.classList.remove('is-mobile-sub');
            if (subPanel) subPanel.hidden = true;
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

    nav.querySelectorAll('a[href]').forEach((link) => {
        link.addEventListener('click', () => {
            if (isMobile()) closeMobileMenu();
        });
    });
})();
