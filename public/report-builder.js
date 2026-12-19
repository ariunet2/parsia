function reportBuilder(options) {
    const report = options.report || {};
    const initial = report.config || {};
    const filters = Array.isArray(initial.filters) ? {operator: 'and', children: initial.filters} : (initial.filters || {operator: 'and', children: []});
    return {
        sources: options.sources, templates: options.templates, source: report.data_source || initial.data_source || '', fields: [], name: report.name || '', description: report.description || '',
        config: {columns: [], grouping: [], sorting: [], date_range: {}, chart: {type: 'bar', x_axis: '', y_axis: ''}, conditional_formats: [], ...initial, filters},
        groupField: initial.grouping?.[0]?.field || '', sortField: initial.sorting?.[0]?.field || '', sortDirection: initial.sorting?.[0]?.direction || 'asc', comparisonMode: initial.comparison?.mode || '', comparisonFrom: initial.comparison?.from || '', comparisonTo: initial.comparison?.to || '',
        busy: false, error: '', status: '', previewData: null,
        init() { this.config.chart ||= {type:'bar',x_axis:'',y_axis:''}; this.config.columns.forEach(c => { if (!c.aggregation) c.aggregation = 'none'; }); if (this.source) this.loadFields(); this.$nextTick(() => this.renderFilters()); },
        async applyTemplate(key) { const t0 = this.templates[key]; if (!t0) return; if (this.source && !confirm('تنظیمات فعلی با قالب جایگزین می‌شوند. ادامه می‌دهید؟')) return; const t = JSON.parse(JSON.stringify(t0.config || {})); this.source = t0.data_source; this.config = {columns:[],grouping:[],sorting:[],date_range:{},chart:{type:'bar',x_axis:'',y_axis:''},conditional_formats:[],...t,filters:Array.isArray(t.filters) ? {operator:'and',children:t.filters} : (t.filters || {operator:'and',children:[]})}; this.config.chart ||= {type:'bar',x_axis:'',y_axis:''}; this.comparisonMode = t.comparison?.mode || ''; this.comparisonFrom = t.comparison?.from || ''; this.comparisonTo = t.comparison?.to || ''; this.config.columns.forEach(c => { if (!c.aggregation) c.aggregation = 'none'; }); await this.loadFields(); },
        async loadFields() { try { const r = await fetch(options.fieldsUrl.replace('__SOURCE__', encodeURIComponent(this.source))); if (!r.ok) throw Error(); const data = await r.json(); this.fields = data.fields || []; this.$nextTick(() => this.renderFilters()); } catch (_) { this.error = 'دریافت فیلدها ناموفق بود.'; } },
        async changeSource(value) { if (this.source && value !== this.source && !confirm('با تغییر منبع، تنظیمات وابسته پاک می‌شوند. ادامه می‌دهید؟')) { this.$nextTick(() => { document.getElementById('rb-source').value = this.source; }); return; } this.source = value; this.fields = []; this.config.columns = []; this.config.filters = {operator:'and',children:[]}; this.config.grouping = []; this.config.sorting = []; this.config.conditional_formats = []; this.groupField = ''; this.sortField = ''; this.previewData = null; if (value) await this.loadFields(); this.$nextTick(() => this.renderFilters()); },
        fieldMeta(key) { return this.fields.find(f => f.field === key); },
        selectedColumns() { return this.config.columns.filter(c => c.field).map(c => ({field:c.field,label:c.label || this.fieldMeta(c.field)?.label || c.field,type:c.formula || c.aggregation === 'count' ? 'number' : this.fieldMeta(c.field)?.type})); },
        numericColumns() { return this.selectedColumns().filter(c => !this.config.columns.find(x => x.field === c.field)?.formula && ['number','integer','decimal','float','currency'].includes(c.type)); },
        groupColumns() { return this.selectedColumns().filter(c => { const col = this.config.columns.find(x => x.field === c.field); return !col.formula && col.aggregation === 'none' && this.fieldMeta(c.field)?.groupable !== false; }); },
        aggregationOptions(column) { return column.formula ? ['none'] : (this.fieldMeta(column.field)?.aggregations || ['none']); },
        setColumnField(column, value) { column.field = value; const allowed = this.aggregationOptions(column); if (!allowed.includes(column.aggregation)) column.aggregation = allowed[0] || 'none'; },
        operandKind(value) { return typeof value === 'number' ? '__number__' : value; },
        setOperand(formula, side, value) { formula[side] = value === '__number__' ? 0 : value; },
        columnType(key) { return this.selectedColumns().find(c => c.field === key)?.type || 'text'; },
        move(items, index, delta) { const other = index + delta; if (other < 0 || other >= items.length) return; [items[index], items[other]] = [items[other], items[index]]; },
        addFilter() { this.config.filters.children.push({field:'', operator:'equals', value:''}); this.renderFilters(); },
        addGroup() { this.config.filters.children.push({operator:'and',children:[]}); this.renderFilters(); },
        renderFilters() {
            const root = this.$refs.filterRoot; if (!root) return; root.replaceChildren();
            const element = (tag, text) => { const el = document.createElement(tag); if (text) el.textContent = text; return el; };
            const select = (label, value, choices, change) => { const wrap = element('label', label); const input = element('select'); input.className = 'crm-select'; choices.forEach(([v,t]) => { const o = element('option', t); o.value = v; input.append(o); }); input.value = value; input.addEventListener('change', () => change(input.value)); wrap.append(input); return wrap; };
            const button = (text, fn) => { const b = element('button', text); b.type = 'button'; b.className = 'crm-btn'; b.addEventListener('click', fn); return b; };
            const group = (node, parent, depth) => { const box = element('fieldset'); box.className = 'rb-group'; box.append(element('legend', depth ? 'گروه شرط' : 'شرط‌های گزارش')); box.append(select('ترکیب شرط‌ها', node.operator, [['and','همه شرط‌ها (و)'],['or','حداقل یکی (یا)']], v => node.operator = v));
                node.children.forEach((child, i) => {
                    if (Array.isArray(child.children)) { group(child, box, depth + 1); return; }
                    const row = element('fieldset'); row.className = 'rb-row'; row.append(element('legend', 'شرط ' + (i+1)));
                    row.append(select('فیلد', child.field, [['','انتخاب کنید'], ...this.fields.filter(f => f.filterable !== false).map(f => [f.field,f.label])], v => { child.field = v; child.operator = 'equals'; child.value = ''; this.renderFilters(); }));
                    const type = this.fields.find(f => f.field === child.field)?.type;
                    const operators = [['equals','برابر'],['not_equals','نابرابر'],['in','در فهرست'],['not_in','خارج از فهرست'],['is_null','خالی است'],['is_not_null','خالی نیست']];
                    if (['number','integer','decimal','float','currency','date','datetime'].includes(type)) operators.push(['greater_than','بزرگ‌تر'],['greater_or_equal','بزرگ‌تر یا برابر'],['less_than','کوچک‌تر'],['less_or_equal','کوچک‌تر یا برابر'],['between','بین']);
                    if (['text','string'].includes(type)) operators.push(['contains','شامل'],['not_contains','شامل نباشد'],['starts_with','شروع با'],['ends_with','پایان با']);
                    if (!operators.some(o => o[0] === child.operator)) operators.push([child.operator,child.operator]);
                    row.append(select('عملگر', child.operator, operators, v => { child.operator = v; child.value = ['in','not_in'].includes(v) ? [] : v === 'between' ? {min:'',max:''} : v === 'is_null' || v === 'is_not_null' ? null : ''; this.renderFilters(); }));
                    const inputFor = (title, value, change) => { const label = element('label',title); const input = element('input'); input.className = 'crm-input'; input.value = value ?? ''; input.addEventListener('input', () => change(input.value)); label.append(input); row.append(label); };
                    if (child.operator === 'between') { inputFor('از', child.value?.min, v => { child.value = {...child.value,min:v}; }); inputFor('تا', child.value?.max, v => { child.value = {...child.value,max:v}; }); }
                    else if (['in','not_in'].includes(child.operator)) inputFor('مقادیر (با ویرگول جدا کنید)', Array.isArray(child.value) ? child.value.join(', ') : '', v => child.value = v.split(',').map(x => x.trim()).filter(Boolean));
                    else if (!['is_null','is_not_null'].includes(child.operator)) inputFor('مقدار',child.value,v => child.value = v);
                    row.append(button('حذف شرط', () => { node.children.splice(i,1); this.renderFilters(); })); box.append(row);
                });
                if (depth) { box.append(button('افزودن شرط', () => { node.children.push({field:'',operator:'equals',value:''}); this.renderFilters(); }), button('افزودن زیرگروه', () => { node.children.push({operator:'and',children:[]}); this.renderFilters(); }), button('حذف گروه', () => { const find = (n) => { const i = n.children.indexOf(node); if (i >= 0) n.children.splice(i,1); else n.children.filter(c => c.children).forEach(find); }; find(this.config.filters); this.renderFilters(); })); } parent.append(box); };
            group(this.config.filters, root, 0);
        },
        payload() { const config = JSON.parse(JSON.stringify(this.config)); config.data_source = this.source; if (!config.chart?.x_axis && !config.chart?.y_axis) delete config.chart; if (this.comparisonMode) config.comparison = {mode:this.comparisonMode,...(this.comparisonMode === 'custom' ? {from:this.comparisonFrom,to:this.comparisonTo} : {})}; else delete config.comparison; config.columns.forEach(c => { if (c.formula) ['left','right'].forEach(k => { if (c.formula[k] !== '' && !isNaN(Number(c.formula[k]))) c.formula[k] = Number(c.formula[k]); }); }); return {name:this.name,description:this.description,data_source:this.source,config}; },
        async request(url, method, body) { const response = await fetch(url,{method,headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify(body)}); const data = await response.json(); if (!response.ok || !data.success) throw Error(data.message || 'درخواست ناموفق بود.'); return data; },
        async preview() { this.error = ''; this.busy = true; this.status = 'در حال دریافت پیش‌نمایش'; try { this.previewData = (await this.request(options.previewUrl,'POST',this.payload())).data; window.ReportResults.render(this.$refs.results, this.previewData, {formats:this.config.conditional_formats}); this.status = 'پیش‌نمایش آماده است.'; } catch (e) { this.error = e.message; this.status = ''; } finally { this.busy = false; } },
        async save() { this.error = ''; if (!this.name.trim() || !this.source || !this.config.columns.length) { this.error = 'نام، منبع و حداقل یک ستون را مشخص کنید.'; return; } this.busy = true; this.status = 'در حال ذخیره'; try { const data = await this.request(options.saveUrl,report.id ? 'PATCH' : 'POST',this.payload()); window.location.href = options.showUrl.replace('__ID__',encodeURIComponent(data.report.id)); } catch (e) { this.error = e.message; this.status = ''; } finally { this.busy = false; } },
        valueAt(row, path) { return path.split('.').reduce((value, key) => value?.[key], row) ?? ''; }
    };
}




