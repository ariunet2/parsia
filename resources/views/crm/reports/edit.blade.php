@extends('crm.layout')

@section('title', 'ویرایش گزارش: ' . $report->name)

@section('breadcrumbs')
    <a href="{{ route('crm.dashboard') }}">خانه</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <a href="{{ route('crm.reports.index') }}">گزارش‌ساز</a>
    <span class="crm-breadcrumb-sep" aria-hidden="true"><svg class="crm-icon crm-icon-sm" style="transform:scaleX(-1)"><use href="{{ asset('crm-icons.svg') }}#chevron-left"></use></svg></span>
    <span aria-current="page">ویرایش</span>
@endsection

@section('subtitle', 'ویرایش تنظیمات گزارش')

@section('content')
<div x-data="reportBuilder({{ $report->id }})">
    <!-- منبع داده -->
    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">منبع داده</h2>
        </div>
        <div class="crm-card-body">
            <div class="crm-grid-2">
                @foreach($dataSources as $source)
                    <button @click="selectDataSource('{{ $source['key'] }}')"
                            type="button"
                            class="crm-tpl-card"
                            :class="config.data_source === '{{ $source['key'] }}' ? 'crm-tpl-active' : ''">
                        <div class="crm-tpl-name">{{ $source['label'] }}</div>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <!-- ستون‌ها -->
    <div class="crm-card" x-show="config.data_source" x-cloak>
        <div class="crm-card-head">
            <h2 class="crm-card-title">ستون‌ها</h2>
        </div>
        <div class="crm-card-body">
            <template x-for="(column, index) in config.columns" :key="index">
                <div class="crm-row-fields">
                    <select x-model="column.field" @change="updatePreview()" class="crm-select">
                        <option value="">انتخاب فیلد</option>
                        <template x-for="field in availableFields" :key="field.field">
                            <option :value="field.field" x-text="field.label"></option>
                        </template>
                    </select>
                    <input type="text" x-model="column.label" @input="updatePreview()" 
                           placeholder="عنوان" class="crm-input">
                    <button @click="removeColumn(index)" type="button" class="crm-btn-icon-danger">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#x"></use></svg>
                    </button>
                </div>
            </template>
            <button @click="addColumn()" type="button" class="crm-btn">+ افزودن ستون</button>
        </div>
    </div>

    <!-- فیلترها -->
    <div class="crm-card" x-show="config.data_source" x-cloak>
        <div class="crm-card-head">
            <h2 class="crm-card-title">فیلترها</h2>
        </div>
        <div class="crm-card-body">
            <template x-for="(filter, index) in config.filters" :key="index">
                <div class="crm-filter-row">
                    <select x-model="filter.field" @change="updatePreview()" class="crm-select">
                        <option value="">انتخاب فیلد</option>
                        <template x-for="field in availableFields" :key="field.field">
                            <option :value="field.field" x-text="field.label"></option>
                        </template>
                    </select>
                    <select x-model="filter.operator" @change="updatePreview()" class="crm-select">
                        <option value="equals">برابر</option>
                        <option value="contains">شامل</option>
                        <option value="greater_than">بزرگتر از</option>
                        <option value="less_than">کوچکتر از</option>
                    </select>
                    <input type="text" x-model="filter.value" @input="updatePreview()" 
                           placeholder="مقدار" class="crm-input">
                    <button @click="removeFilter(index)" type="button" class="crm-btn-icon-danger">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#x"></use></svg>
                    </button>
                </div>
            </template>
            <button @click="addFilter()" type="button" class="crm-btn">+ افزودن فیلتر</button>
        </div>
    </div>

    <!-- نمودار -->
    <div class="crm-card" x-show="config.data_source" x-cloak>
        <div class="crm-card-head">
            <h2 class="crm-card-title">نمودار</h2>
        </div>
        <div class="crm-card-body">
            <div class="crm-form-grid">
                <div class="crm-field">
                    <label class="crm-label" for="chart-type">نوع نمودار</label>
                    <select id="chart-type" x-model="config.chart.type" @change="updatePreview()" class="crm-select">
                        <option value="bar">ستونی</option>
                        <option value="line">خطی</option>
                        <option value="pie">دایره‌ای</option>
                        <option value="donut">حلقه‌ای</option>
                        <option value="area">ناحیه</option>
                    </select>
                </div>
                <div class="crm-field">
                    <label class="crm-label" for="chart-x">محور X</label>
                    <select id="chart-x" x-model="config.chart.x_axis" @change="updatePreview()" class="crm-select">
                        <option value="">انتخاب</option>
                        <template x-for="col in config.columns" :key="col.field">
                            <option :value="col.field" x-text="col.label"></option>
                        </template>
                    </select>
                </div>
            </div>
            
            <!-- پیش‌نمایش نمودار -->
            <div class="crm-chart-box">
                <div x-show="loading" class="crm-spinner"></div>
                <div x-show="!loading && previewData">
                    <div class="crm-text-muted" x-text="previewData?.row_count + ' ردیف'"></div>
                    <div id="preview-chart" style="height: 320px;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ذخیره -->
    <div class="crm-card">
        <div class="crm-card-head">
            <h2 class="crm-card-title">اطلاعات گزارش</h2>
        </div>
        <div class="crm-card-body">
            <div class="crm-form-stack">
                <div class="crm-field">
                    <label class="crm-label" for="report-name">نام گزارش <span class="crm-req">*</span></label>
                    <input type="text" id="report-name" x-model="reportName" class="crm-input" required>
                </div>
                <div class="crm-field">
                    <label class="crm-label" for="report-desc">توضیحات</label>
                    <textarea id="report-desc" x-model="reportDescription" rows="2" class="crm-textarea"></textarea>
                </div>
                <div class="crm-actions">
                    <button @click="saveReport()" type="button" class="crm-btn crm-btn-primary">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#save"></use></svg>
                        ذخیره تغییرات
                    </button>
                    <a href="{{ route('crm.reports.show', $report) }}" class="crm-btn">انصراف</a>
                    <button @click="deleteReport()" type="button" class="crm-btn" style="margin-right: auto; color: var(--danger);">
                        <svg class="crm-icon" aria-hidden="true"><use href="{{ asset('crm-icons.svg') }}#trash"></use></svg>
                        حذف گزارش
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function reportBuilder(reportId) {
    return {
        reportId: reportId,
        config: @json($report->config),
        reportName: @json($report->name),
        reportDescription: @json($report->description),
        availableFields: [],
        previewData: null,
        loading: false,
        previewTimeout: null,

        async init() {
            if (this.config.data_source) {
                await this.loadFields(this.config.data_source);
            }
        },

        async selectDataSource(source) {
            this.config.data_source = source;
            await this.loadFields(source);
            this.updatePreview();
        },

        async loadFields(source) {
            try {
                const response = await fetch(`/crm/reports/fields/${source}`);
                const data = await response.json();
                this.availableFields = data.fields;
            } catch (error) {
                console.error('Load fields error:', error);
            }
        },

        addColumn() {
            if (this.config.columns.length < 15) {
                this.config.columns.push({ field: '', label: '', visible: true });
            }
        },

        removeColumn(index) {
            this.config.columns.splice(index, 1);
            this.updatePreview();
        },

        addFilter() {
            if (this.config.filters.length < 10) {
                this.config.filters.push({ field: '', operator: 'equals', value: '' });
            }
        },

        removeFilter(index) {
            this.config.filters.splice(index, 1);
            this.updatePreview();
        },

        updatePreview() {
            clearTimeout(this.previewTimeout);
            this.previewTimeout = setTimeout(() => this.fetchPreview(), 500);
        },

        async fetchPreview() {
            if (!this.config.data_source || this.config.columns.length === 0) return;
            
            this.loading = true;
            try {
                const response = await fetch('/crm/reports/preview', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({ data_source: this.config.data_source, config: this.config })
                });
                const data = await response.json();
                this.previewData = data.data;
                this.$nextTick(() => this.renderChart());
            } catch (error) {
                console.error('Preview error:', error);
            }
            this.loading = false;
        },

        renderChart() {
            // ECharts will be integrated here
        },

        async saveReport() {
            if (!this.reportName || !this.config.data_source || this.config.columns.length === 0) {
                alert('لطفاً نام، منبع داده و حداقل یک ستون را انتخاب کنید');
                return;
            }

            try {
                const response = await fetch(`/crm/reports/${this.reportId}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        name: this.reportName,
                        description: this.reportDescription,
                        data_source: this.config.data_source,
                        config: this.config
                    })
                });
                const data = await response.json();
                if (data.success) {
                    window.location.href = `/crm/reports/${this.reportId}`;
                }
            } catch (error) {
                console.error('Save error:', error);
                alert('خطا در ذخیره گزارش');
            }
        },

        async deleteReport() {
            if (!confirm('آیا مطمئن هستید که می‌خواهید این گزارش را حذف کنید؟')) {
                return;
            }

            try {
                const response = await fetch(`/crm/reports/${this.reportId}`, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                if (data.success) {
                    window.location.href = '/crm/reports';
                }
            } catch (error) {
                console.error('Delete error:', error);
                alert('خطا در حذف گزارش');
            }
        }
    }
}
</script>

<style>
.crm-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 12px;
}

.crm-tpl-card {
    padding: 16px;
    border: 2px solid var(--border);
    border-radius: var(--radius-md);
    text-align: right;
    background: var(--surface);
    transition: all 0.15s var(--ease);
    cursor: pointer;
}

.crm-tpl-card:hover {
    border-color: var(--brand);
    background: var(--surface-hover);
}

.crm-tpl-active {
    border-color: var(--brand) !important;
    background: var(--brand-soft) !important;
}

.crm-tpl-name {
    font-weight: 700;
    color: var(--ink);
    margin-bottom: 4px;
}

.crm-row-fields {
    display: grid;
    grid-template-columns: 2fr 1fr auto;
    gap: 8px;
    margin-bottom: 12px;
    align-items: center;
}

.crm-filter-row {
    display: grid;
    grid-template-columns: 2fr 1fr 1.5fr auto;
    gap: 8px;
    margin-bottom: 12px;
    align-items: center;
}

.crm-btn-icon-danger {
    padding: 8px;
    border: none;
    background: transparent;
    color: var(--danger);
    cursor: pointer;
    border-radius: var(--radius-sm);
    transition: background 0.15s var(--ease);
}

.crm-btn-icon-danger:hover {
    background: var(--danger-bg);
}

.crm-chart-box {
    margin-top: 20px;
    padding: 20px;
    background: var(--surface-subtle);
    border-radius: var(--radius-md);
    min-height: 360px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.crm-spinner {
    width: 32px;
    height: 32px;
    border: 3px solid var(--border);
    border-top-color: var(--brand);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

[x-cloak] {
    display: none !important;
}
</style>
@endsection
