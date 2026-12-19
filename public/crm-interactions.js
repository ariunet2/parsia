(function () {
    'use strict';
    const form = document.getElementById('ix-form-el');
    if (!form) return;

    const search = document.getElementById('ix-customer-search');
    const idInput = document.getElementById('ix-customer-id');
    const hint = document.getElementById('ix-customer-hint');
    const options = Array.from(document.querySelectorAll('#ix-customers option'));
    const storeUrl = form.dataset.storeUrl;
    const presets = JSON.parse(form.dataset.presets || '{}');

    function setCustomer(id) {
        idInput.value = id || '';
        form.action = id ? storeUrl.replace('__ID__', id) : '#';
    }

    function resolve() {
        const text = search.value.trim();
        const match = options.find((o) => o.value === text);
        if (match) {
            setCustomer(match.dataset.id);
            search.value = match.value.split(' — ')[0];
            hint.hidden = true;
            search.setCustomValidity('');
            return true;
        }
        if (idInput.value) {
            const current = options.find((o) => o.dataset.id === idInput.value);
            if (current && current.value.split(' — ')[0] === text) return true;
        }
        setCustomer('');
        return false;
    }

    search.addEventListener('change', () => { if (!resolve() && search.value.trim()) hint.hidden = false; });
    search.addEventListener('input', () => { if (options.some((o) => o.value === search.value.trim())) resolve(); });

    if (idInput.value) setCustomer(idInput.value);

    form.addEventListener('submit', (event) => {
        if (!resolve()) {
            event.preventDefault();
            hint.hidden = false;
            search.setCustomValidity('مشتری را از فهرست انتخاب کنید.');
            search.reportValidity();
            search.focus();
        }
    });

    form.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') form.requestSubmit();
    });

    function fire(el) {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    form.querySelectorAll('.ix-chips[data-fill] .ix-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            const target = document.querySelector(chip.parentElement.dataset.fill);
            if (target) { target.value = chip.dataset.value; target.focus(); }
        });
    });

    form.querySelectorAll('[data-preset]').forEach((chip) => {
        chip.addEventListener('click', () => {
            const date = document.getElementById('ix-next-date');
            const time = document.getElementById('ix-next-time');
            if (date && presets[chip.dataset.preset]) { date.value = presets[chip.dataset.preset]; fire(date); }
            if (time && !time.value) time.value = '10:00';
        });
    });

    // Auto-submit the list filters when a select changes.
    const filters = document.getElementById('ix-filters');
    if (filters) filters.querySelectorAll('select').forEach((s) => s.addEventListener('change', () => filters.requestSubmit()));

    // Move focus to the customer field when jumping from a row's "new call" link.
    if (location.hash === '#ix-form' && !idInput.value) search.focus();
    else if (location.hash === '#ix-form') document.getElementById('ix-subject').focus();
})();
