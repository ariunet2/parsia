@if ($followUps->isEmpty())
    <div class="ix-empty">
        <p><strong>پیگیری‌ای برای نمایش وجود ندارد.</strong></p>
        <p class="crm-page-sub">وضعیت یا فیلترها را تغییر دهید؛ پیگیری جدید هنگام ثبت تماس در بخش «اقدام بعدی» ساخته می‌شود.</p>
    </div>
@else
    <noscript><style>.fu-complete-row[hidden] { display: table-row; }</style></noscript>
    <div class="crm-table-wrap">
        <table class="crm-table ix-table fu-table">
            <thead>
                <tr>
                    <th>موعد</th>
                    <th>مشتری</th>
                    <th>پیگیری</th>
                    <th>نوع</th>
                    <th>اولویت</th>
                    <th>مسئول</th>
                    <th>وضعیت</th>
                    <th><span class="sr-only">عملیات</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($followUps as $followUp)
                    @php
                        $st = $followUp->status();
                        $done = $st === 'completed';
                        $dueDay = \Carbon\CarbonImmutable::instance($followUp->due_at)->setTimezone($tz)->startOfDay();
                        $days = (int) $todayDay->diffInDays($dueDay, false);
                        $isToday = ! $done && $days === 0;
                        $rel = match (true) {
                            $done => null,
                            $days < 0 => $fa(abs($days)).' روز معوق',
                            $days === 0 => 'امروز',
                            $days === 1 => 'فردا',
                            default => $fa($days).' روز دیگر',
                        };
                        $rowClass = $done ? 'fu-row--done' : ($st === 'overdue' && $days < 0 ? 'fu-row--overdue' : ($isToday ? 'fu-row--today' : ''));
                        $statusLabel = $done ? 'انجام‌شده' : ($st === 'overdue' ? 'معوق' : ($isToday ? 'امروز' : 'باز'));
                        $statusTone = $done ? 'crm-badge-success' : ($st === 'overdue' ? 'crm-badge-danger' : ($isToday ? 'crm-badge-warning' : 'crm-badge-info'));
                        $formOpen = old('_activity_form') === 'complete-'.$followUp->id && $errors->any();
                    @endphp
                    <tr class="{{ $rowClass }}">
                        <td class="ix-nowrap">
                            {{ \App\Crm\Activity\ActivityTime::format($followUp->due_at) }}
                            @if ($rel)<span class="fu-rel">{{ $rel }}</span>@endif
                        </td>
                        <td><a class="ix-customer" href="{{ route('crm.customers.show', $followUp->customer) }}">{{ $followUp->customer->display_name }}</a></td>
                        <td class="ix-text">
                            <strong>{{ $followUp->title }}</strong>
                            @if ($followUp->result !== null)<span class="ix-note fu-result"><b>نتیجه:</b> {{ $followUp->result }}</span>@endif
                        </td>
                        <td class="ix-nowrap">{{ \App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS[$followUp->kind] ?? $followUp->kind }}</td>
                        <td><span class="crm-badge {{ $priorityTone[$followUp->priority] ?? '' }}">{{ \App\Crm\Activity\ActivityLabels::PRIORITIES[$followUp->priority] ?? $followUp->priority }}</span></td>
                        <td class="ix-nowrap">{{ $followUp->assignedUser?->name ?? '—' }}</td>
                        <td><span class="crm-badge {{ $statusTone }}">{{ $statusLabel }}</span></td>
                        <td class="ix-nowrap fu-actions">
                            @if (! $done && $followUp->can_complete)
                                <button type="button" class="crm-btn crm-btn-soft crm-btn-xs" data-fu-toggle="fu-complete-{{ $followUp->id }}" aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="fu-complete-{{ $followUp->id }}">تکمیل</button>
                            @endif
                        </td>
                    </tr>
                    @if (! $done && $followUp->can_complete)
                        <tr class="fu-complete-row" id="fu-complete-{{ $followUp->id }}" @unless ($formOpen) hidden @endunless>
                            <td colspan="8">
                                <form class="fu-complete" method="POST" action="{{ route('crm.customers.follow-ups.complete', [$followUp->customer, $followUp]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="_activity_form" value="complete-{{ $followUp->id }}">
                                    <input type="hidden" name="_follow_up_id" value="{{ $followUp->id }}">
                                    @if ($formOpen)
                                        <div class="crm-flash is-error" role="alert"><div><strong>نتیجهٔ پیگیری ثبت نشد.</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
                                    @endif
                                    <div class="crm-field">
                                        <label class="crm-label" for="follow-up-result-{{ $followUp->id }}">نتیجهٔ پیگیری «{{ $followUp->title }}»</label>
                                        <textarea class="crm-textarea" id="follow-up-result-{{ $followUp->id }}" name="result" rows="2" required @if (old('_follow_up_id') == $followUp->id && $errors->has('result')) aria-invalid="true" @endif placeholder="چه اتفاقی افتاد؟ مشتری چه گفت؟">{{ old('_follow_up_id') == $followUp->id ? old('result') : '' }}</textarea>
                                        @if (old('_follow_up_id') == $followUp->id) @error('result')<span class="crm-field-error">{{ $message }}</span>@enderror @endif
                                    </div>
                                    <div class="fu-complete__actions">
                                        <button type="submit" class="crm-btn crm-btn-primary crm-btn-sm">ثبت نتیجه و تکمیل</button>
                                        <button type="button" class="crm-btn crm-btn-ghost crm-btn-sm" data-fu-toggle="fu-complete-{{ $followUp->id }}">انصراف</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
@endif
