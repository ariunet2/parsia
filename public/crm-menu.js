const root = document.documentElement;
const menu = document.querySelector('#crm-menu');
const mobileToggle = document.querySelector('#menu-toggle');
const mobileClose = document.querySelector('#menu-close');
const desktopToggle = document.querySelector('#menu-desktop-toggle');
const desktop = matchMedia('(min-width: 64rem)');

function updateDesktopControl() {
    const expanded = !root.classList.contains('menu-compact');
    desktopToggle.setAttribute('aria-expanded', String(expanded));
    desktopToggle.setAttribute('aria-label', expanded ? 'جمع کردن منوی کناری' : 'باز کردن منوی کناری');
    desktopToggle.title = desktopToggle.getAttribute('aria-label');
}

function closeMobileMenu() {
    if (!menu.matches(':modal')) return;
    menu.close();
    mobileToggle.setAttribute('aria-expanded', 'false');
    mobileToggle.focus();
}

function syncLayout() {
    const focusWasInMenu = menu.contains(document.activeElement);
    const focusWasOnMobileToggle = document.activeElement === mobileToggle;

    if (desktop.matches) {
        if (menu.matches(':modal')) menu.close();
        menu.setAttribute('open', '');
        mobileToggle.setAttribute('aria-expanded', 'false');
        if (focusWasInMenu || focusWasOnMobileToggle) desktopToggle.focus();
    } else {
        menu.removeAttribute('open');
        if (focusWasInMenu) mobileToggle.focus();
    }
}

mobileToggle.hidden = mobileClose.hidden = desktopToggle.hidden = false;
root.classList.add('menu-ready');
updateDesktopControl();
syncLayout();

desktopToggle.addEventListener('click', () => {
    root.classList.add('menu-motion');
    const compact = root.classList.toggle('menu-compact');
    updateDesktopControl();
    try { localStorage.setItem('crm-menu-desktop', compact ? 'closed' : 'open'); } catch {}
});

mobileToggle.addEventListener('click', () => {
    menu.showModal();
    mobileToggle.setAttribute('aria-expanded', 'true');
    mobileClose.focus();
});

mobileClose.addEventListener('click', closeMobileMenu);
menu.addEventListener('cancel', event => {
    event.preventDefault();
    closeMobileMenu();
});

menu.addEventListener('click', event => {
    if (event.target === menu && menu.matches(':modal') && event.clientX < menu.getBoundingClientRect().left) {
        closeMobileMenu();
    }
});

desktop.addEventListener('change', syncLayout);
