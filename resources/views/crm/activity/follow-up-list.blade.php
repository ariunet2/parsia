@forelse ($followUps as $followUp)
    @php($followUpStatus = $followUp->status())
    @php($followUpStatusLabel = match ($followUpStatus) { 'today' => 'امروز · باز', 'planned' => 'برنامه‌ریزی‌شده · باز', default => (\App\Crm\Activity\ActivityLabels::STATUSES[$followUpStatus] ?? $followUpStatus) })
    <article class="record">
        <div class="record__head">
            <div>
                <h3><a href="{{ route('crm.customers.show', $followUp->customer) }}">{{ $followUp->customer->display_name }}</a> — {{ $followUp->title }}</h3>
                <div class="record__meta">
                    <span>{{ \App\Crm\Activity\ActivityTime::format($followUp->due_at) }}</span>
                    @if ($followUp->assignedUser)<span>مسئول: {{ $followUp->assignedUser->name }}</span>@endif
                </div>
            </div>
            <span class="badge @if ($followUpStatus === 'overdue') badge--overdue @elseif ($followUpStatus === 'completed') badge--completed @endif">{{ $followUpStatusLabel }}</span>
        </div>
        <p class="status-line"><span class="badge @if ($followUp->priority === 'urgent') badge--urgent @endif">اولویت: {{ \App\Crm\Activity\ActivityLabels::PRIORITIES[$followUp->priority] ?? $followUp->priority }}</span></p>
        @if ($followUp->result !== null)
            <p class="record__body"><strong>نتیجه:</strong> {{ $followUp->result }}</p>
        @endif
        @if ($followUpStatus !== 'completed' && $followUp->can_complete)
            <form class="inline-form" method="POST" action="{{ route('crm.customers.follow-ups.complete', [$followUp->customer, $followUp]) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_activity_form" value="complete-{{ $followUp->id }}">
                <input type="hidden" name="_follow_up_id" value="{{ $followUp->id }}">
                @if (old('_activity_form') === 'complete-'.$followUp->id && $errors->any())
                    <div class="errors" role="alert"><p>نتیجهٔ پیگیری ثبت نشد.</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="field">
                    <label for="follow-up-result-{{ $followUp->id }}">نتیجهٔ پیگیری</label>
                    <textarea id="follow-up-result-{{ $followUp->id }}" name="result" required @if (old('_follow_up_id') == $followUp->id && $errors->has('result')) aria-invalid="true" @endif>{{ old('_follow_up_id') == $followUp->id ? old('result') : '' }}</textarea>
                    @if (old('_follow_up_id') == $followUp->id) @error('result')<span class="danger-text">{{ $message }}</span>@enderror @endif
                </div>
                <div class="form-actions"><button class="button--secondary" type="submit">تکمیل پیگیری</button></div>
            </form>
        @endif
    </article>
@empty
    <p class="muted">پیگیری‌ای برای نمایش وجود ندارد.</p>
@endforelse
