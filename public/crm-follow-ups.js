(function () {
    'use strict';

    document.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-fu-toggle]');
        if (!toggle) return;
        const row = document.getElementById(toggle.dataset.fuToggle);
        if (!row) return;
        const open = row.hidden;
        row.hidden = !open;
        document.querySelectorAll('[data-fu-toggle="' + row.id + '"][aria-expanded]').forEach((b) => b.setAttribute('aria-expanded', String(open)));
        if (open) {
            const field = row.querySelector('textarea');
            if (field) field.focus();
        }
    });

    const filters = document.getElementById('fu-filters');
    if (filters) {
        filters.querySelectorAll('select').forEach((select) => select.addEventListener('change', () => filters.requestSubmit()));
    }
})();
