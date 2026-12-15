@forelse ($interactions as $interaction)
    <article class="record">
        <div class="record__head">
            <div>
                <h3><a href="{{ route('crm.customers.show', $interaction->customer) }}">{{ $interaction->customer->display_name }}</a> — {{ $interaction->subject }}</h3>
                <div class="record__meta">
                    <span>{{ \App\Crm\Activity\ActivityLabels::TYPES[$interaction->type] ?? $interaction->type }}</span>
                    <span>{{ \App\Crm\Activity\ActivityTime::format($interaction->occurred_at) }}</span>
                    @if ($interaction->user)<span>ثبت‌کننده: {{ $interaction->user->name }}</span>@endif
                </div>
            </div>
            <span class="badge">{{ \App\Crm\Activity\ActivityLabels::OUTCOMES[$interaction->outcome] ?? $interaction->outcome }}</span>
        </div>
        @if ($interaction->notes)<p class="record__body">{{ $interaction->notes }}</p>@endif
        @if ($interaction->followUp)
            <div class="record__follow-up panel--soft">
                <strong>اقدام بعدی:</strong> {{ $interaction->followUp->title }}
                <span class="record__meta">{{ \App\Crm\Activity\ActivityTime::format($interaction->followUp->due_at) }} · اولویت: {{ \App\Crm\Activity\ActivityLabels::PRIORITIES[$interaction->followUp->priority] ?? $interaction->followUp->priority }}</span>
                @if ($interaction->followUp->assignedUser)<span class="record__meta">مسئول: {{ $interaction->followUp->assignedUser->name }}</span>@endif
            </div>
        @endif
    </article>
@empty
    <p class="muted">هنوز تعاملی ثبت نشده است.</p>
@endforelse
