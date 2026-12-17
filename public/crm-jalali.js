(function () {
    'use strict';

    const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    const MONTH_NAMES = [
        'فروردین', 'اردیبهشت', 'خرداد',
        'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر',
        'دی', 'بهمن', 'اسفند',
    ];
    const WEEKDAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];

    function toAsciiDigits(str) {
        return String(str || '')
            .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
            .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)));
    }

    function toPersianDigits(str) {
        return String(str).replace(/\d/g, (d) => PERSIAN_DIGITS[Number(d)]);
    }

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function div(a, b) {
        return Math.trunc(a / b);
    }

    function mod(a, b) {
        return a - div(a, b) * b;
    }

    function jalCal(jy) {
        const breaks = [
            -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181,
            1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178,
        ];
        const bl = breaks.length;
        const gy = jy + 621;
        let leapJ = -14;
        let jp = breaks[0];
        let jm;
        let jump = 0;

        if (jy < jp || jy >= breaks[bl - 1]) {
            throw new Error('Invalid Jalali year: ' + jy);
        }

        for (let i = 1; i < bl; i += 1) {
            jm = breaks[i];
            jump = jm - jp;
            if (jy < jm) break;
            leapJ = leapJ + div(jump, 33) * 8 + div(mod(jump, 33), 4);
            jp = jm;
        }

        let n = jy - jp;
        leapJ = leapJ + div(n, 33) * 8 + div(mod(n, 33) + 3, 4);
        if (mod(jump, 33) === 4 && jump - n === 4) leapJ += 1;

        const leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150;
        const march = 20 + leapJ - leapG;

        if (jump - n < 6) {
            n = n - jump + div(jump + 4, 33) * 33;
        }
        let leap = mod(mod(n + 1, 33) - 1, 4);
        if (leap === -1) leap = 4;

        return { leap, gy, march };
    }

    function g2d(gy, gm, gd) {
        let d =
            div((gy + div(gm - 8, 6) + 100100) * 1461, 4) +
            div(153 * mod(gm + 9, 12) + 2, 5) +
            gd -
            34840408;
        d = d - div(div(gy + 100100 + div(gm - 8, 6), 100) * 3, 4) + 752;
        return d;
    }

    function d2g(jdn) {
        let j = 4 * jdn + 139361631;
        j = j + div(div(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        const i = div(mod(j, 1461), 4) * 5 + 308;
        const gd = div(mod(i, 153), 5) + 1;
        const gm = mod(div(i, 153), 12) + 1;
        const gy = div(j, 1461) - 100100 + div(8 - gm, 6);
        return { gy, gm, gd };
    }

    function j2d(jy, jm, jd) {
        const r = jalCal(jy);
        return g2d(r.gy, 3, r.march) + (jm - 1) * 31 - div(jm, 7) * (jm - 7) + jd - 1;
    }

    function d2j(jdn) {
        const gy = d2g(jdn).gy;
        let jy = gy - 621;
        const r = jalCal(jy);
        const jdn1f = g2d(gy, 3, r.march);
        let k = jdn - jdn1f;
        let jm;
        let jd;

        if (k >= 0) {
            if (k <= 185) {
                jm = 1 + div(k, 31);
                jd = mod(k, 31) + 1;
                return { jy, jm, jd };
            }
            k -= 186;
        } else {
            jy -= 1;
            k += 179;
            if (r.leap === 1) k += 1;
        }
        jm = 7 + div(k, 30);
        jd = mod(k, 30) + 1;
        return { jy, jm, jd };
    }

    function toJalaali(gy, gm, gd) {
        return d2j(g2d(gy, gm, gd));
    }

    function toGregorian(jy, jm, jd) {
        return d2g(j2d(jy, jm, jd));
    }

    function isLeapJalaaliYear(jy) {
        return jalCal(jy).leap === 0;
    }

    function jalaaliMonthLength(jy, jm) {
        if (jm <= 6) return 31;
        if (jm <= 11) return 30;
        return isLeapJalaaliYear(jy) ? 30 : 29;
    }

    function dayOfWeek(jy, jm, jd) {
        const g = toGregorian(jy, jm, jd);
        const jsDay = new Date(g.gy, g.gm - 1, g.gd).getDay();
        return (jsDay + 1) % 7;
    }

    function todayJalaali() {
        const now = new Date();
        return toJalaali(now.getFullYear(), now.getMonth() + 1, now.getDate());
    }

    function parseValue(raw, withTime) {
        const cleaned = toAsciiDigits(raw).trim().replace(/-/g, '/');
        if (!cleaned) return null;
        const m = cleaned.match(/^(\d{4})\/(\d{1,2})\/(\d{1,2})(?:\s+(\d{1,2}):(\d{1,2}))?$/);
        if (!m) return null;
        const jy = Number(m[1]);
        const jm = Number(m[2]);
        const jd = Number(m[3]);
        if (jm < 1 || jm > 12) return null;
        if (jd < 1 || jd > jalaaliMonthLength(jy, jm)) return null;
        const hh = withTime && m[4] !== undefined ? Math.min(23, Math.max(0, Number(m[4]))) : 12;
        const mm = withTime && m[5] !== undefined ? Math.min(59, Math.max(0, Number(m[5]))) : 0;
        return { jy, jm, jd, hh, mm };
    }

    function formatValue(jy, jm, jd, hh, mm, withTime) {
        const base = `${jy}/${pad2(jm)}/${pad2(jd)}`;
        return withTime ? `${base} ${pad2(hh)}:${pad2(mm)}` : base;
    }

    function initPicker(root) {
        const input = root.querySelector('[data-jalali-display]');
        const toggle = root.querySelector('[data-jalali-toggle]');
        const popover = root.querySelector('[data-jalali-popover]');
        if (!input || !toggle || !popover) return;

        const withTime = root.dataset.mode === 'datetime';
        let view = todayJalaali();
        let selected = null;

        function syncFromInput() {
            const parsed = parseValue(input.value, withTime);
            selected = parsed;
            if (parsed) {
                view = { jy: parsed.jy, jm: parsed.jm };
            }
        }

        function setValue(jy, jm, jd, hh, mm) {
            input.value = formatValue(jy, jm, jd, hh, mm, withTime);
            selected = { jy, jm, jd, hh, mm };
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function render() {
            const today = todayJalaali();
            const firstDow = dayOfWeek(view.jy, view.jm, 1);
            const daysInMonth = jalaaliMonthLength(view.jy, view.jm);
            const hh = selected ? selected.hh : 9;
            const mm = selected ? selected.mm : 0;

            const yearOptions = [];
            for (let y = today.jy - 5; y <= today.jy + 5; y += 1) {
                yearOptions.push(`<option value="${y}" ${y === view.jy ? 'selected' : ''}>${toPersianDigits(y)}</option>`);
            }

            const monthOptions = MONTH_NAMES.map((name, idx) => {
                const m = idx + 1;
                return `<option value="${m}" ${m === view.jm ? 'selected' : ''}>${name}</option>`;
            }).join('');

            let cells = '';
            for (let i = 0; i < firstDow; i += 1) {
                cells += '<span class="crm-jalali-empty"></span>';
            }
            for (let d = 1; d <= daysInMonth; d += 1) {
                const isToday = today.jy === view.jy && today.jm === view.jm && today.jd === d;
                const isSelected = selected && selected.jy === view.jy && selected.jm === view.jm && selected.jd === d;
                const cls = ['crm-jalali-day'];
                if (isToday) cls.push('is-today');
                if (isSelected) cls.push('is-selected');
                cells += `<button type="button" class="${cls.join(' ')}" data-day="${d}">${toPersianDigits(d)}</button>`;
            }

            popover.innerHTML = `
                <div class="crm-jalali-head">
                    <button type="button" class="crm-jalali-nav" data-nav="-1" aria-label="ماه قبل">
                        <svg class="crm-icon" aria-hidden="true"><use href="${window.crmIconsUrl || '/crm-icons.svg'}#chevron-right"/></svg>
                    </button>
                    <div class="crm-jalali-selects">
                        <select data-month aria-label="ماه">${monthOptions}</select>
                        <select data-year aria-label="سال">${yearOptions.join('')}</select>
                    </div>
                    <button type="button" class="crm-jalali-nav" data-nav="1" aria-label="ماه بعد">
                        <svg class="crm-icon" aria-hidden="true"><use href="${window.crmIconsUrl || '/crm-icons.svg'}#chevron-left"/></svg>
                    </button>
                </div>
                <div class="crm-jalali-weekdays">
                    ${WEEKDAYS.map((w) => `<span>${w}</span>`).join('')}
                </div>
                <div class="crm-jalali-grid">${cells}</div>
                ${withTime ? `
                <div class="crm-jalali-time">
                    <label>ساعت</label>
                    <input type="text" data-hour value="${pad2(hh)}" maxlength="2" dir="ltr" inputmode="numeric" aria-label="ساعت">
                    <span>:</span>
                    <input type="text" data-minute value="${pad2(mm)}" maxlength="2" dir="ltr" inputmode="numeric" aria-label="دقیقه">
                </div>` : ''}
                <div class="crm-jalali-foot">
                    <button type="button" class="crm-btn crm-btn-ghost crm-btn-xs" data-today>امروز</button>
                    <button type="button" class="crm-btn crm-btn-ghost crm-btn-xs" data-clear>پاک کردن</button>
                </div>
            `;
        }

        function open() {
            syncFromInput();
            popover.hidden = false;
            root.classList.add('is-open');
            render();
        }

        function close() {
            popover.hidden = true;
            root.classList.remove('is-open');
        }

        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (popover.hidden) open();
            else close();
        });

        input.addEventListener('focus', () => {
            if (popover.hidden) open();
        });

        input.addEventListener('blur', () => {
            const ascii = toAsciiDigits(input.value).trim().replace(/-/g, '/');
            if (ascii !== input.value) {
                input.value = ascii;
            }
        });

        popover.addEventListener('click', (e) => {
            e.stopPropagation();
            const nav = e.target.closest('[data-nav]');
            if (nav) {
                const delta = Number(nav.dataset.nav);
                let m = view.jm + delta;
                let y = view.jy;
                if (m < 1) { m = 12; y -= 1; }
                if (m > 12) { m = 1; y += 1; }
                view = { jy: y, jm: m };
                render();
                return;
            }

            const dayBtn = e.target.closest('[data-day]');
            if (dayBtn) {
                const d = Number(dayBtn.dataset.day);
                const hourEl = popover.querySelector('[data-hour]');
                const minEl = popover.querySelector('[data-minute]');
                const hh = hourEl ? Math.min(23, Math.max(0, Number(toAsciiDigits(hourEl.value)) || 0)) : 0;
                const mm = minEl ? Math.min(59, Math.max(0, Number(toAsciiDigits(minEl.value)) || 0)) : 0;
                setValue(view.jy, view.jm, d, hh, mm);
                if (!withTime) close();
                else render();
                return;
            }

            if (e.target.closest('[data-today]')) {
                const t = todayJalaali();
                view = { jy: t.jy, jm: t.jm };
                const hourEl = popover.querySelector('[data-hour]');
                const minEl = popover.querySelector('[data-minute]');
                const hh = hourEl ? Math.min(23, Math.max(0, Number(toAsciiDigits(hourEl.value)) || 9)) : 9;
                const mm = minEl ? Math.min(59, Math.max(0, Number(toAsciiDigits(minEl.value)) || 0)) : 0;
                setValue(t.jy, t.jm, t.jd, hh, mm);
                close();
                return;
            }

            if (e.target.closest('[data-clear]')) {
                input.value = '';
                selected = null;
                input.dispatchEvent(new Event('change', { bubbles: true }));
                close();
            }
        });

        popover.addEventListener('change', (e) => {
            if (e.target.matches('[data-month]')) {
                view.jm = Number(e.target.value);
                render();
            } else if (e.target.matches('[data-year]')) {
                view.jy = Number(e.target.value);
                render();
            }
        });

        document.addEventListener('click', (e) => {
            if (!root.contains(e.target)) close();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !popover.hidden) close();
        });
    }

    function boot() {
        document.querySelectorAll('[data-jalali-picker]').forEach(initPicker);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
