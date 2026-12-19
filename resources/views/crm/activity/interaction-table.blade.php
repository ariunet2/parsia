@php($tones = ['successful' => 'crm-badge-success', 'no_answer' => 'crm-badge-warning', 'needs_follow_up' => 'crm-badge-info', 'other' => ''])
@if ($interactions->isEmpty())
    <div class="ix-empty">
        <p><strong>تماسی پیدا نشد.</strong></p>
        <p class="crm-page-sub">با فرم «ثبت سریع تماس» اولین تماس را ثبت کنید یا فیلترها را تغییر دهید.</p>
    </div>
@else
    <div class="crm-table-wrap">
        <table class="crm-table ix-table">
            <thead>
                <tr>
                    <th>زمان</th>
                    <th>مشتری</th>
                    <th>نوع</th>
                    <th>موضوع و شرح</th>
                    <th>نتیجه</th>
                    <th>اقدام بعدی</th>
                    <th>ثبت‌کننده</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($interactions as $interaction)
                    <tr>
                        <td class="ix-nowrap">{{ \App\Crm\Activity\ActivityTime::format($interaction->occurred_at) }}</td>
                        <td>
                            <a class="ix-customer" href="{{ route('crm.customers.show', $interaction->customer) }}">{{ $interaction->customer->display_name }}</a>
                            <a class="ix-again" href="{{ route('crm.interactions.index', ['customer' => $interaction->customer_id]) }}#ix-form" title="ثبت تماس جدید برای این مشتری">+ تماس جدید</a>
                        </td>
                        <td class="ix-nowrap">{{ \App\Crm\Activity\ActivityLabels::TYPES[$interaction->type] ?? $interaction->type }}</td>
                        <td class="ix-text">
                            <strong>{{ $interaction->subject }}</strong>
                            @if ($interaction->notes)<span class="ix-note" title="{{ $interaction->notes }}">{{ \Illuminate\Support\Str::limit($interaction->notes, 110) }}</span>@endif
                        </td>
                        <td><span class="crm-badge {{ $tones[$interaction->outcome] ?? '' }}">{{ \App\Crm\Activity\ActivityLabels::OUTCOMES[$interaction->outcome] ?? $interaction->outcome }}</span></td>
                        <td class="ix-text">
                            @if ($interaction->followUp)
                                <strong>{{ $interaction->followUp->title }}</strong>
                                <span class="ix-note">{{ \App\Crm\Activity\ActivityTime::format($interaction->followUp->due_at) }}@if ($interaction->followUp->assignedUser) · {{ $interaction->followUp->assignedUser->name }}@endif</span>
                            @else
                                <span class="ix-note">—</span>
                            @endif
                        </td>
                        <td class="ix-nowrap">{{ $interaction->user?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
