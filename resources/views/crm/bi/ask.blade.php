@extends('crm.layout')

@section('head')
    @parent
    @vite(['resources/css/app.css'])
@endsection

@section('title', 'گزارش‌ساز فارسی')

@section('content')
    <div class="mx-auto max-w-6xl space-y-6 px-2 py-4">
        <header class="space-y-2">
            <h1 class="text-2xl font-semibold text-slate-900">گزارش را به زبان خودتان بخواهید</h1>
            <p class="text-slate-600">سؤال را بنویسید یا یکی از نمونه‌ها را بزنید. نتیجه از دادهٔ همین سامانه ساخته می‌شود و قابل ذخیره و ویرایش است.</p>
        </header>

        @if (session('status'))
            <p class="rounded-lg bg-emerald-50 px-4 py-3 text-emerald-900">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('crm.bi.ask.run') }}" class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
            @csrf
            <label class="block text-sm font-medium text-slate-800" for="question">سؤال</label>
            <textarea id="question" name="question" rows="3" required maxlength="500" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-base text-slate-900">{{ old('question', $question) }}</textarea>
            @error('question')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-white" type="submit">ساخت گزارش</button>
        </form>

        <div class="flex flex-wrap gap-2">
            @foreach ($examples as $example)
                <button type="button" class="rounded-full border border-slate-300 bg-white px-3 py-1 text-sm text-slate-700" onclick="document.getElementById('question').value = this.textContent">{{ $example }}</button>
            @endforeach
        </div>

        @foreach ($answer['blocks'] ?? [] as $block)
            <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-semibold text-slate-900">{{ $block['title'] }}</h2>
                    @if (!empty($block['level']))
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-700">{{ $block['level'] }}</span>
                    @endif
                </div>
                <p class="text-sm leading-6 text-slate-600">{{ $block['note'] }}</p>

                @if (($block['type'] ?? '') === 'factors')
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="border-b text-right text-slate-500">
                                <th class="py-2">شاخص</th><th>این ماه</th><th>ماه قبل</th><th>تغییر</th><th>نوع</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($block['factors'] as $factor)
                                <tr class="border-b border-slate-100">
                                    <td class="py-2">{{ $factor['label'] }}<div class="text-xs text-slate-500">{{ $factor['reason'] }}</div></td>
                                    <td>{{ is_numeric($factor['current']) ? number_format((float) $factor['current'], 0) : '—' }}</td>
                                    <td>{{ is_numeric($factor['previous']) ? number_format((float) $factor['previous'], 0) : '—' }}</td>
                                    <td>{{ is_numeric($factor['delta']) ? number_format((float) $factor['delta'], 0) : '—' }}</td>
                                    <td>{{ $factor['level'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="text-sm text-slate-800">اقدام پیشنهادی: {{ $block['action'] }}</p>
                @endif

                @if (($block['type'] ?? '') === 'report')
                    @php
                        $rows = $block['result']['data'] ?? [];
                        $columns = $block['result']['columns'] ?? [];
                        $chart = $block['result']['chart']['data'] ?? null;
                        $max = 0;
                        if ($chart) {
                            foreach ($chart['series'][0]['data'] ?? [] as $value) {
                                $max = max($max, abs((float) $value));
                            }
                        }
                    @endphp
                    @if ($chart && $max > 0)
                        <div class="space-y-2">
                            @foreach ($chart['labels'] as $index => $label)
                                @php $value = (float) ($chart['series'][0]['data'][$index] ?? 0); @endphp
                                <div class="grid grid-cols-[12rem_1fr_auto] items-center gap-3 text-sm">
                                    <span class="truncate">{{ $label }}</span>
                                    <span class="h-3 rounded bg-slate-800" style="width: {{ max(2, abs($value) / $max * 100) }}%"></span>
                                    <span>{{ number_format($value, 0) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-sm">
                            <thead>
                                <tr class="border-b text-right text-slate-500">
                                    @foreach ($columns as $column)
                                        <th class="px-2 py-2">{{ $column['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $row)
                                    <tr class="border-b border-slate-100">
                                        @foreach ($columns as $column)
                                            <td class="px-2 py-2">{{ is_numeric($row[$column['field']] ?? null) ? number_format((float) $row[$column['field']], 0) : ($row[$column['field']] ?? '—') }}</td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr><td class="py-3 text-slate-500" colspan="{{ max(count($columns), 1) }}">در این بازه ردیفی نیست.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if (!empty($block['result']['comparison']['summary']))
                        <p class="text-sm text-slate-700">مقایسه با دورهٔ قبل در جمع ستون‌های عددی محاسبه شده است. برای جزئیات، گزارش را ذخیره کنید.</p>
                    @endif
                    <form method="POST" action="{{ route('crm.bi.ask.save') }}">
                        @csrf
                        <input type="hidden" name="title" value="{{ $block['title'] }}">
                        <input type="hidden" name="source" value="{{ $block['source'] }}">
                        <input type="hidden" name="config" value="{{ json_encode($block['config'], JSON_UNESCAPED_UNICODE) }}">
                        <button class="rounded-lg border border-slate-900 px-4 py-2 text-sm" type="submit">ذخیره، ویرایش و خروجی</button>
                    </form>
                @endif

                @if (($block['type'] ?? '') === 'table')
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-sm">
                            <thead>
                                <tr class="border-b text-right text-slate-500">
                                    @foreach ($block['columns'] as $column)
                                        <th class="px-2 py-2">{{ $column }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($block['rows'] as $row)
                                    <tr class="border-b border-slate-100">
                                        @foreach ($block['columns'] as $column)
                                            <td class="px-2 py-2">{{ is_numeric($row[$column] ?? null) ? number_format((float) $row[$column], 0) : ($row[$column] ?? '—') }}</td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr><td class="py-3 text-slate-500" colspan="{{ max(count($block['columns']), 1) }}">ردیفی پیدا نشد.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif

                @if (!empty($block['customers']))
                    <form method="POST" action="{{ route('crm.bi.ask.follow-ups') }}">
                        @csrf
                        <input type="hidden" name="title" value="پیگیری نتیجهٔ {{ $block['title'] }}">
                        @foreach ($block['customers'] as $customerId)
                            <input type="hidden" name="customers[]" value="{{ $customerId }}">
                        @endforeach
                        <button class="rounded-lg bg-amber-700 px-4 py-2 text-sm text-white" type="submit">ساخت فهرست پیگیری برای این مشتری‌ها</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
@endsection
