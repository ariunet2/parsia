@forelse ($stages as $stage)
                <section class="pipeline-column" data-tone="{{ $loop->index % 5 }}" data-stage-id="{{ $stage->id }}" aria-labelledby="stage-title-{{ $stage->id }}">
                    <header class="pipeline-column__heading">
                        <div class="pipeline-column__top">
                            <h2 id="stage-title-{{ $stage->id }}">{{ $stage->name }}</h2>
                            <span class="badge">{{ $stage->opportunities->count() }}</span>
                        </div>
                        <p class="pipeline-column__sum"><bdi>{{ $organization->formatMoney($stage->opportunities->sum('value')) }}</bdi> {{ $organization->currencyLabel() }}</p>
                    </header>
                    <ul class="opportunity-cards">
                        @forelse ($stage->opportunities as $opportunity)
                            @php($isOverdue = $opportunity->status === 'open' && $opportunity->follow_up_at && $opportunity->follow_up_at->isPast())
                            <li class="opportunity-card" data-opportunity-card data-opportunity-id="{{ $opportunity->id }}" data-stage-id="{{ $stage->id }}">
                                <div class="opportunity-card__row">
                                    <a class="opportunity-card__title" href="{{ route('crm.opportunities.show', $opportunity) }}">{{ $opportunity->customer->display_name }}</a>
                                    @if ($opportunity->status !== 'open')<span class="badge badge--{{ $opportunity->status }}">{{ $opportunity->status === 'won' ? 'موفق' : 'ناموفق' }}</span>@endif
                                </div>
                                <p class="opportunity-card__products">{{ implode('، ', $opportunity->products ?? []) ?: 'محصول ثبت نشده' }}</p>
                                <p class="opportunity-card__value"><bdi>{{ $organization->formatMoney($opportunity->value) }}</bdi> <small>{{ $organization->currencyLabel() }}</small></p>
                                <div class="opportunity-card__prob" style="--p: {{ max(0, min(100, (int) $opportunity->probability)) }}%" title="احتمال موفقیت {{ $opportunity->probability }}٪">
                                    <span class="opportunity-card__bar" aria-hidden="true"></span>
                                    <span class="opportunity-card__pct">احتمال موفقیت {{ $opportunity->probability }}٪</span>
                                </div>
                                <dl class="opportunity-card__facts">
                                    <div><dt>کارشناس</dt><dd>{{ $opportunity->assignee?->name ?? 'بدون مسئول' }}</dd></div>
                                    <div class="{{ $isOverdue ? 'is-overdue' : '' }}"><dt>پیگیری</dt><dd>{{ $formatDate($opportunity->follow_up_at) }}@if ($isOverdue) · عقب‌افتاده@endif</dd></div>
                                </dl>
                                @if ($opportunity->status === 'open')
                                    <form class="card-move" method="POST" action="{{ route('crm.opportunities.move', $opportunity) }}" data-move-form>
                                        @csrf @method('PATCH')
                                        <label for="move-{{ $opportunity->id }}">انتقال به:</label>
                                        <select id="move-{{ $opportunity->id }}" name="sales_stage_id" data-auto-submit>
                                            @foreach ($stages as $destination)
                                                <option value="{{ $destination->id }}" @selected((int) $destination->id === (int) $opportunity->sales_stage_id)>{{ $destination->name }}</option>
                                            @endforeach
                                        </select>
                                        <noscript><button class="button--secondary" type="submit">انتقال</button></noscript>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="stage-empty">کارتی اینجا نیست.<br><span>کارت را به این ستون بکشید.</span></li>
                        @endforelse
                    </ul>
                </section>
            @empty
                <div class="panel empty-state">
                    <h2>این پایپ‌لاین هنوز مرحله‌ای ندارد</h2>
                    <p>برای شروع، روی «مدیریت مراحل» بزنید و یک مرحله اضافه کنید.</p>
                </div>
            @endforelse
