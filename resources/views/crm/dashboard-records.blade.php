<div class="db-records">
    @forelse ($items as $followUp)
        @php $priority = $followUp->priority ?? 'normal'; $tone = ['urgent' => 'danger', 'important' => 'warning', 'normal' => ''][$priority] ?? ''; @endphp
        <a class="db-record" href="{{ route('crm.customers.show', $followUp->customer) }}">
            <span class="db-record-icon {{ $tone ? "db-record-icon--$tone" : '' }}">{!! $icon($followUp->kind === 'phone' ? 'phone' : 'tasks') !!}</span>
            <span class="db-record-body">
                <b>{{ $followUp->title }}</b>
                <span>{{ $followUp->customer->display_name }}</span>
            </span>
            <span class="db-record-meta">
                @if ($tone)<span class="db-pill db-pill--{{ $tone }}">{{ $labels::PRIORITIES[$priority] }}</span>@endif
                {{ \App\Crm\Activity\ActivityTime::format($followUp->due_at) }}
            </span>
        </a>
    @empty
        <p class="db-empty">{{ $empty }}</p>
    @endforelse
</div>
