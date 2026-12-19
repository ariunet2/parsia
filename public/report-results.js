(() => {
    'use strict';

    const number = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 12 });
    const toneLabels = { positive: 'مطلوب', warning: 'هشدار', negative: 'نامطلوب' };
    const palette = ['#4272df', '#13806d', '#a76216', '#9354b4', '#ba4969', '#54758e'];
    const create = (tag, style = '', value) => {
        const node = document.createElement(tag);
        if (style) node.className = style;
        if (value !== undefined) node.textContent = value;
        return node;
    };
    const text = value => value == null || value === '' ? '—' :
        typeof value === 'number' ? number.format(value) : String(value);

    function panel(title) {
        const section = create('section', 'crm-card');
        const header = create('div', 'crm-card-head');
        header.append(create('h2', 'crm-card-title', title));
        section.append(header);
        return section;
    }

    function table(label, columns, rows, headerCell, bodyCell) {
        const wrap = create('div', 'crm-table-wrap report-table-wrap');
        wrap.tabIndex = 0;
        wrap.setAttribute('role', 'region');
        wrap.setAttribute('aria-label', label);
        const grid = create('table', 'crm-table');
        const heading = grid.createTHead().insertRow();
        columns.forEach(column => {
            const cell = create('th');
            cell.scope = 'col';
            if (headerCell) headerCell(cell, column);
            else cell.textContent = column.label;
            heading.append(cell);
        });
        const body = grid.createTBody();
        rows.forEach((row, index) => {
            const line = body.insertRow();
            columns.forEach(column => {
                const cell = line.insertCell();
                if (bodyCell) bodyCell(cell, row, column, index);
                else cell.append(create('bdi', '', text(row[column.field])));
            });
        });
        wrap.append(grid);
        return wrap;
    }

    function matchingTone(value, rules, type) {
        const normalize = item => String(item ?? '').toLocaleLowerCase('fa');
        const compare = (left, right) => {
            const a = normalize(left);
            const b = normalize(right);
            const numeric = type === 'number' && a.trim() !== '' && b.trim() !== '' &&
                Number.isFinite(Number(a)) && Number.isFinite(Number(b));
            return numeric ? Number(a) - Number(b) : a.localeCompare(b, 'fa');
        };
        for (const rule of rules) {
            if (!Object.hasOwn(toneLabels, rule.style)) continue;
            if (rule.operator === 'is_null' && value == null) return rule.style;
            if (rule.operator === 'is_not_null' && value != null) return rule.style;
            if (value == null) continue;
            const left = normalize(value);
            const right = normalize(rule.value);
            const difference = compare(value, rule.value);
            const included = Array.isArray(rule.value) && rule.value.some(item => compare(value, item) === 0);
            const matches = {
                equals: difference === 0, not_equals: difference !== 0,
                in: included, not_in: !included,
                contains: left.includes(right), not_contains: !left.includes(right),
                starts_with: left.startsWith(right), ends_with: left.endsWith(right),
                greater_than: difference > 0, greater_or_equal: difference >= 0,
                less_than: difference < 0, less_or_equal: difference <= 0,
                between: rule.value?.min != null && rule.value?.max != null &&
                    compare(value, rule.value.min) >= 0 && compare(value, rule.value.max) <= 0,
            };
            if (matches[rule.operator] === true) return rule.style;
        }
        return null;
    }

    function pagination(result, pageUrl) {
        const { page, per_page: perPage, row_count: count } = result;
        if (!pageUrl || !perPage || !page || count <= perPage) return null;

        const pages = Math.ceil(count / perPage);
        const navigation = create('nav', 'report-pagination');
        navigation.setAttribute('aria-label', 'صفحه‌های گزارش');
        const link = (label, destination, relation) => {
            const url = new URL(pageUrl, window.location.href);
            url.searchParams.set('page', destination);
            const anchor = create('a', 'crm-btn crm-btn-sm', label);
            anchor.href = url.href;
            anchor.rel = relation;
            return anchor;
        };
        if (page > 1) navigation.append(link('صفحهٔ قبل', page - 1, 'prev'));
        navigation.append(create('span', 'crm-text-muted', `صفحهٔ ${number.format(page)} از ${number.format(pages)}`));
        if (page < pages) navigation.append(link('صفحهٔ بعد', page + 1, 'next'));
        return navigation;
    }

    function summaryCards(summary, label) {
        const list = create('dl', 'report-summary');
        Object.entries(summary).forEach(([field, value]) => {
            const card = create('div', 'crm-card report-stat');
            const amount = create('dd');
            amount.append(create('bdi', '', text(value)));
            card.append(create('dt', '', label(field)), amount);
            list.append(card);
        });
        return list;
    }

    function comparisonTable(comparison, label) {
        const section = panel('مقایسه با دورهٔ پیشین');
        const columns = [
            { field: 'label', label: 'شاخص' }, { field: 'current', label: 'دورهٔ جاری' },
            { field: 'previous', label: 'دورهٔ پیشین' }, { field: 'delta', label: 'تغییر' },
            { field: 'percent', label: 'درصد تغییر' },
        ];
        const rows = [];
        const addMetrics = (metrics, group) => {
            Object.entries(metrics ?? {}).forEach(([field, metric]) => rows.push({
                ...metric,
                label: group ? `${group} · ${label(field)}` : label(field),
                percent: metric.percent == null ? null : `${number.format(metric.percent)}٪`,
            }));
        };
        addMetrics(comparison.summary);
        for (const row of comparison.rows ?? []) {
            const group = Object.entries(row.group ?? {}).map(([field, value]) => `${label(field)}: ${text(value)}`).join('، ');
            addMetrics(row.metrics, group);
        }
        if (!rows.length) return null;
        if (comparison.truncated) section.append(create('p', 'report-result-note', 'نمایش گروه‌های مقایسه محدود شده است.'));
        section.append(table('مقایسه با دورهٔ پیشین', columns, rows));
        return section;
    }

    const graphic = (tag, properties) => {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [key, value] of Object.entries(properties)) node.setAttribute(key, value);
        return node;
    };

    function pie(svg, values) {
        if (values.some(value => value === null || value < 0)) return false;
        const total = values.reduce((sum, value) => sum + value, 0);
        if (!total) return false;
        let start = 0;
        const point = turn => [360 + 126 * Math.sin(turn * 2 * Math.PI), 145 - 126 * Math.cos(turn * 2 * Math.PI)];
        values.forEach((value, index) => {
            if (!value) return;
            const fill = palette[index % palette.length];
            const fraction = value / total;
            if (fraction === 1) svg.append(graphic('circle', { cx: 360, cy: 145, r: 126, fill }));
            else {
                svg.append(graphic('path', {
                    d: `M 360 145 L ${point(start).join(' ')} A 126 126 0 ${Number(fraction > 0.5)} 1 ${point(start + fraction).join(' ')} Z`,
                    fill,
                }));
            }
            start += fraction;
        });
        return true;
    }

    function cartesian(svg, type, matrix, labels) {
        const values = matrix.flat().filter(value => value !== null);
        if (!values.length) return false;
        const min = Math.min(0, ...values);
        const max = Math.max(0, ...values);
        const scale = value => 254 - ((value - min) / (max - min || 1)) * 220;
        const step = 620 / labels.length;
        const baseline = scale(0);
        svg.append(graphic('line', { x1: 72, x2: 698, y1: baseline, y2: baseline, class: 'report-chart-axis' }));
        [...new Set([max, 0, min])].forEach(value => {
            const tick = graphic('text', { x: 64, y: scale(value) + 4, 'text-anchor': 'end', class: 'report-chart-tick' });
            tick.textContent = new Intl.NumberFormat('fa-IR', { notation: 'compact' }).format(value);
            svg.append(tick);
        });
        const labelStep = Math.ceil(labels.length / 6);
        labels.forEach((value, index) => {
            if (index % labelStep !== 0) return;
            const tick = graphic('text', { x: 72 + step * (index + 0.5), y: 272, 'text-anchor': 'middle', class: 'report-chart-tick' });
            const category = text(value);
            tick.textContent = category.length > 12 ? `${category.slice(0, 12)}…` : category;
            svg.append(tick);
        });
        matrix.forEach((series, seriesIndex) => {
            const color = palette[seriesIndex % palette.length];
            const width = Math.min(38, step * 0.8 / matrix.length);
            let last = null;
            series.forEach((value, index) => {
                if (value === null) {
                    last = null;
                    return;
                }
                const x = 72 + step * (index + 0.5);
                const y = scale(value);
                if (type === 'line') {
                    if (last) svg.append(graphic('line', { x1: last.x, y1: last.y, x2: x, y2: y, stroke: color, 'stroke-width': 3 }));
                    svg.append(graphic('circle', { cx: x, cy: y, r: 3, fill: color }));
                    last = { x, y };
                } else {
                    svg.append(graphic('rect', {
                        x: x + (seriesIndex - matrix.length / 2) * width, y: Math.min(y, baseline),
                        width: Math.max(0.5, width - 1), height: Math.max(1, Math.abs(y - baseline)), fill: color,
                    }));
                }
            });
        });
        return true;
    }

    function chartPanel(chart, label, print) {
        const labels = chart.data?.labels ?? [];
        const series = chart.data?.series ?? [];
        if (!labels.length || !series.length) return null;
        const section = panel('نمودار');
        const body = create('div', 'crm-card-body');
        const svg = graphic('svg', { viewBox: '0 0 720 280', 'aria-hidden': 'true', class: 'report-chart' });
        const matrix = series.map(line => labels.map((_, index) => {
            const value = line.data[index];
            return value == null || value === '' || !Number.isFinite(Number(value)) ? null : Number(value);
        }));
        const isPie = chart.type === 'pie' || chart.type === 'donut';
        const drawn = isPie ? matrix.length === 1 && pie(svg, matrix[0]) : cartesian(svg, chart.type, matrix, labels);
        if (drawn) {
            body.append(svg);
            const legend = create('ul', 'report-chart-legend');
            const names = isPie ? labels : series.map(line => label(line.name));
            names.forEach((name, index) => {
                const item = create('li');
                const swatch = create('span', 'report-chart-swatch');
                swatch.style.backgroundColor = palette[index % palette.length];
                swatch.setAttribute('aria-hidden', 'true');
                item.append(swatch, create('bdi', '', text(name)));
                legend.append(item);
            });
            body.append(legend);
        }
        const values = create('details', 'report-chart-values');
        values.open = print || !drawn;
        values.append(create('summary', '', 'جدول داده‌های نمودار'));
        const columns = [{ field: 'category', label: 'دسته' }, ...series.map((line, axis) => ({
            field: axis, label: label(line.name),
        }))];
        const rows = labels.map((category, index) => Object.assign({ category }, matrix.map(line => line[index])));
        values.append(table('داده‌های نمودار', columns, rows));
        body.append(values);
        section.append(body);
        return section;
    }

    function drilldownRows(columns, rows) {
        const hasInvoice = columns.some(column => column.field === 'invoice_id' || column.field === 'invoice_number');
        if (!hasInvoice) return table('جزئیات ردیف', columns, rows);

        const invoices = new Map();
        const remaining = [];
        for (const row of rows) {
            const key = row.invoice_id ?? row.invoice_number;
            if (key == null || key === '') {
                remaining.push(row);
                continue;
            }
            if (!invoices.has(key)) invoices.set(key, []);
            invoices.get(key).push(row);
        }
        if (!invoices.size) return table('جزئیات ردیف', columns, rows);

        const groups = create('div', 'report-invoices');
        const invoiceColumns = columns.filter(column => !['invoice_id', 'invoice_number'].includes(column.field));
        const itemColumns = invoiceColumns.length ? invoiceColumns : columns;
        for (const [key, items] of invoices) {
            const invoice = create('details', 'report-invoice');
            invoice.open = invoices.size === 1;
            const heading = create('summary');
            const identifier = items[0].invoice_number ?? key;
            heading.append(create('span', '', 'فاکتور '), create('bdi', '', text(identifier)),
                create('span', 'crm-text-muted', ` · ${number.format(items.length)} ردیف`));
            invoice.append(heading, table(`اقلام فاکتور ${text(identifier)}`, itemColumns, items));
            groups.append(invoice);
        }
        if (remaining.length) groups.append(table('جزئیات ردیف‌های بدون فاکتور', columns, remaining));
        return groups;
    }

    function drilldownDialog(endpoint) {
        const dialog = create('dialog', 'report-drilldown');
        dialog.setAttribute('aria-label', 'جزئیات ردیف');
        const header = create('div', 'crm-card-head');
        const close = create('button', 'crm-btn crm-btn-sm', 'بستن');
        close.type = 'button';
        close.autofocus = true;
        close.addEventListener('click', () => dialog.close());
        header.append(create('h2', 'crm-card-title', 'جزئیات ردیف'), close);
        const body = create('div', 'crm-card-body');
        const status = create('p', 'crm-text-muted');
        status.setAttribute('role', 'status');
        const detail = create('div');
        body.append(status, detail);
        dialog.append(header, body);
        let pending;
        dialog.addEventListener('close', () => pending?.abort());

        return {
            element: dialog,
            async open(locator) {
                pending?.abort();
                const controller = new AbortController();
                pending = controller;
                detail.replaceChildren();
                status.textContent = 'در حال دریافت جزئیات…';
                dialog.showModal();
                try {
                    const url = new URL(endpoint, window.location.href);
                    url.searchParams.set('locator', JSON.stringify(locator));
                    const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } });
                    if (!response.ok) throw new Error();
                    const { success, data } = await response.json();
                    if (!success || !data) throw new Error();
                    const rows = data.data ?? [];
                    status.textContent = rows.length ?
                        `${number.format(rows.length)} ردیف${data.truncated ? ' از نتایج' : ''}` :
                        'جزئیاتی برای این ردیف پیدا نشد.';
                    if (rows.length) detail.append(drilldownRows(data.columns, rows));
                } catch (error) {
                    if (!controller.signal.aborted) status.textContent = 'دریافت جزئیات ممکن نشد. دوباره تلاش کنید.';
                }
            },
        };
    }

    function render(target, result, options = {}) {
        const { columns = [], data: rows = [], summary = {}, chart, comparison } = result;
        const labels = new Map(columns.map(column => [column.field, column.label]));
        const label = field => labels.get(field) ?? field;
        const content = document.createDocumentFragment();
        if (Object.keys(summary ?? {}).length) content.append(summaryCards(summary, label));
        if (comparison) {
            const section = comparisonTable(comparison, label);
            if (section) content.append(section);
        }
        if (chart) {
            const section = chartPanel(chart, label, options.print);
            if (section) content.append(section);
        }

        const results = panel('نتایج گزارش');
        const count = result.row_count ?? rows.length;
        results.firstChild.append(create('span', 'crm-text-muted', `${number.format(count)} ردیف`));
        if (result.truncated && !(options.pageUrl && result.per_page)) {
            results.append(create('p', 'report-result-note', `نمایش به ${number.format(rows.length)} ردیف محدود شده است.`));
        }

        const detailColumn = options.drilldownUrl && rows.some(row => row.__drilldown);
        const rules = new Map();
        for (const rule of result.conditional_formats ?? options.formats ?? []) {
            const list = rules.get(rule.field) ?? [];
            list.push(rule);
            rules.set(rule.field, list);
        }
        if (rows.length) {
            const offset = (result.page - 1) * (result.per_page ?? 0) || 0;
            const visible = [...columns];
            if (options.pageUrl && result.page) visible.unshift({ field: '__row_number', label: 'ردیف' });
            if (detailColumn) visible.push({ field: '__drilldown', label: 'جزئیات' });
            const header = (cell, column) => {
                cell.textContent = column.label;
                if (!options.sortUrl || column.field.startsWith('__')) return;
                const sorted = options.sort === column.field;
                const descending = sorted && options.direction === 'desc';
                if (sorted) cell.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
                const url = new URL(options.sortUrl, window.location.href);
                url.searchParams.set('sort', column.field);
                url.searchParams.set('direction', sorted && !descending ? 'desc' : 'asc');
                const link = create('a', 'report-sort', column.label);
                link.href = url.href;
                const icon = create('span', '', descending ? '↓' : sorted ? '↑' : '↕');
                icon.setAttribute('aria-hidden', 'true');
                link.append(icon);
                cell.replaceChildren(link);
            };
            const fill = (cell, row, column, index) => {
                const value = row[column.field];
                const rowNumber = index + offset + 1;
                if (column.field === '__row_number') {
                    cell.textContent = number.format(rowNumber);
                    return;
                }
                if (column.field === '__drilldown') {
                    if (value && dialog) {
                        const button = create('button', 'crm-btn crm-btn-sm', 'مشاهدهٔ جزئیات');
                        button.type = 'button';
                        button.setAttribute('aria-label', `مشاهدهٔ جزئیات ردیف ${number.format(rowNumber)}`);
                        button.addEventListener('click', () => dialog.open(value));
                        cell.append(button);
                    }
                    return;
                }
                cell.append(create('bdi', '', text(value)));
                const tone = matchingTone(value, rules.get(column.field) ?? [], column.type);
                if (tone) {
                    cell.classList.add(`report-cell-${tone}`);
                    cell.append(create('span', 'report-cell-tag', toneLabels[tone]));
                }
            };
            const dialog = detailColumn ? drilldownDialog(options.drilldownUrl) : null;
            results.append(table('نتایج گزارش', visible, rows, header, fill));
            if (dialog) content.append(dialog.element);
        } else {
            results.append(create('p', 'crm-empty', 'ردیفی با این تنظیمات پیدا نشد.'));
        }
        const pages = pagination(result, options.pageUrl);
        if (pages) results.append(pages);
        content.append(results);
        target.classList.add('report-rendered');
        target.replaceChildren(content);
    }

    window.ReportResults = { render };
    document.querySelectorAll('[data-report-result]').forEach(root => {
        const payload = JSON.parse(root.querySelector('[data-report-payload]').textContent);
        render(root.querySelector('[data-report-content]'), payload.result, payload.options);
    });
    document.querySelector('[data-report-print]')?.addEventListener('click', () => window.print());
})();
