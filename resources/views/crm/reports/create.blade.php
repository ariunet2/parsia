@extends('crm.layout')

@section('content')
<div x-data="reportBuilder()" class="max-w-7xl mx-auto px-4 py-8">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">ساخت گزارش جدید</h1>
        <p class="text-sm text-gray-600">گزارش دلخواه خود را بسازید</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Form -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Step 1: Templates -->
            <div class="bg-white rounded-lg shadow p-6">
                <h2 class="text-lg font-semibold mb-4">قالب‌های آماده</h2>
                <div class="grid grid-cols-2 gap-3">
                    @foreach($templates as $template)
                        <button @click="loadTemplate('{{ $template['name'] }}')"
                                class="p-4 border-2 rounded-lg text-right hover:border-indigo-500 transition"
                                :class="selectedTemplate === '{{ $template['name'] }}' ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200'">
                            <div class="font-medium text-gray-900">{{ $template['name'] }}</div>
                            <div class="text-sm text-gray-600 mt-1">{{ $template['description'] }}</div>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Step 2: Data Source -->
            <div class="bg-white rounded-lg shadow p-6">
                <h2 class="text-lg font-semibold mb-4">منبع داده</h2>
                <div class="grid grid-cols-2 gap-3">
                    @foreach($dataSources as $source)
                        <button @click="selectDataSource('{{ $source['key'] }}')"
                                class="p-4 border-2 rounded-lg text-right hover:border-indigo-500 transition"
                                :class="config.data_source === '{{ $source['key'] }}' ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200'">
                            <div class="font-medium text-gray-900">{{ $source['label'] }}</div>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Step 3: Columns -->
            <div class="bg-white rounded-lg shadow p-6" x-show="config.data_source">
                <h2 class="text-lg font-semibold mb-4">ستون‌ها</h2>
                <template x-for="(column, index) in config.columns" :key="index">
                    <div class="flex gap-2 mb-3 items-center">
                        <select x-model="column.field" @change="updatePreview()" class="flex-1 rounded-md border-gray-300">
                            <option value="">انتخاب فیلد</option>
                            <template x-for="field in availableFields" :key="field.field">
                                <option :value="field.field" x-text="field.label"></option>
                            </template>
                        </select>
                        <input type="text" x-model="column.label" @input="updatePreview()" 
                               placeholder="عنوان" class="w-32 rounded-md border-gray-300">
                        <button @click="removeColumn(index)" class="text-red-600 hover:text-red-800">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </template>
                <button @click="addColumn()" class="mt-2 text-indigo-600 hover:text-indigo-800 text-sm">
                    + افزودن ستون
                </button>
            </div>

            <!-- Step 4: Filters -->
            <div class="bg-white rounded-lg shadow p-6" x-show="config.data_source">
                <h2 class="text-lg font-semibold mb-4">فیلترها</h2>
                <template x-for="(filter, index) in config.filters" :key="index">
                    <div class="grid grid-cols-3 gap-2 mb-3">
                        <select x-model="filter.field" @change="updatePreview()" class="rounded-md border-gray-300">
                            <option value="">انتخاب فیلد</option>
                            <template x-for="field in availableFields" :key="field.field">
                                <option :value="field.field" x-text="field.label"></option>
                            </template>
                        </select>
                        <select x-model="filter.operator" @change="updatePreview()" class="rounded-md border-gray-300">
                            <option value="equals">برابر</option>
                            <option value="contains">شامل</option>
                            <option value="greater_than">بزرگتر از</option>
                            <option value="less_than">کوچکتر از</option>
                        </select>
                        <input type="text" x-model="filter.value" @input="updatePreview()" 
                               placeholder="مقدار" class="rounded-md border-gray-300">
                    </div>
                </template>
                <button @click="addFilter()" class="mt-2 text-indigo-600 hover:text-indigo-800 text-sm">
                    + افزودن فیلتر
                </button>
            </div>

            <!-- Step 5: Chart -->
            <div class="bg-white rounded-lg shadow p-6" x-show="config.data_source">
                <h2 class="text-lg font-semibold mb-4">نمودار</h2>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">نوع نمودار</label>
                        <select x-model="config.chart.type" @change="updatePreview()" class="w-full rounded-md border-gray-300">
                            <option value="bar">ستونی</option>
                            <option value="line">خطی</option>
                            <option value="pie">دایره‌ای</option>
                            <option value="donut">حلقه‌ای</option>
                            <option value="area">ناحیه</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">محور X</label>
                        <select x-model="config.chart.x_axis" @change="updatePreview()" class="w-full rounded-md border-gray-300">
                            <option value="">انتخاب</option>
                            <template x-for="col in config.columns" :key="col.field">
                                <option :value="col.field" x-text="col.label"></option>
                            </template>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Save -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">نام گزارش</label>
                        <input type="text" x-model="reportName" class="w-full rounded-md border-gray-300" placeholder="گزارش من">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">توضیحات</label>
                        <textarea x-model="reportDescription" rows="2" class="w-full rounded-md border-gray-300"></textarea>
                    </div>
                    <button @click="saveReport()" class="w-full bg-indigo-600 text-white py-2 rounded-lg hover:bg-indigo-700">
                        ذخیره گزارش
                    </button>
                </div>
            </div>
        </div>

        <!-- Live Preview -->
        <div class="lg:col-span-1">
            <div class="bg-white rounded-lg shadow p-6 sticky top-6">
                <h2 class="text-lg font-semibold mb-4">پیش‌نمایش</h2>
                <div x-show="loading" class="text-center py-8">
                    <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600 mx-auto"></div>
                </div>
                <div x-show="!loading && previewData">
                    <div class="text-sm text-gray-600 mb-4" x-text="previewData?.row_count + ' ردیف'"></div>
                    <div id="preview-chart" class="h-64"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function reportBuilder() {
    return {
        config: {
            data_source: '',
            columns: [],
            filters: [],
            chart: { type: 'bar', x_axis: '', y_axis: '' }
        },
        reportName: '',
        reportDescription: '',
        availableFields: [],
        previewData: null,
        loading: false,
        selectedTemplate: null,
        previewTimeout: null,

        init() {
            // Initialize
        },

        async selectDataSource(source) {
            this.config.data_source = source;
            await this.loadFields(source);
            this.updatePreview();
        },

        async loadFields(source) {
            const response = await fetch(`/crm/reports/fields/${source}`);
            const data = await response.json();
            this.availableFields = data.fields;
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
            const response = await fetch('/crm/reports', {
                method: 'POST',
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
                window.location.href = '/crm/reports/' + data.report.id;
            }
        },

        async loadTemplate(name) {
            this.selectedTemplate = name;
            // Load template config
        }
    }
}
</script>
@endsection
