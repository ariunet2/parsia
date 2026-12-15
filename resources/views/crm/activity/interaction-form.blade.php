<section class="panel" aria-labelledby="interaction-form-title">
    <h2 id="interaction-form-title">ثبت تعامل</h2>
    @php($interactionOld = old('_activity_form') === 'interaction')
    @if (old('_activity_form') === 'interaction' && $errors->any())
        <div class="errors" role="alert">
            <p>لطفاً موارد مشخص‌شده را بررسی کنید.</p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ route('crm.customers.interactions.store', $customer) }}">
        @csrf
        <input type="hidden" name="_activity_form" value="interaction">
        <div class="form-grid">
            <fieldset class="fieldset field--full">
                <legend>نوع تعامل</legend>
                <div class="choice-row">
                    @foreach (\App\Crm\Activity\ActivityLabels::TYPES as $value => $label)
                        <label class="choice"><input type="radio" name="type" value="{{ $value }}" @checked(($interactionOld ? old('type', 'phone') : 'phone') === $value) required> {{ $label }}</label>
                    @endforeach
                </div>
                @if ($interactionOld && $errors->has('type'))<span class="danger-text">{{ $errors->first('type') }}</span>@endif
            </fieldset>
            <div class="field">
                <label for="interaction-date">تاریخ</label>
                <input id="interaction-date" name="date" type="text" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱" autocomplete="off" value="{{ $interactionOld ? old('date') : '' }}" aria-describedby="interaction-date-hint" @if ($interactionOld && $errors->has('date')) aria-invalid="true" @endif required>
                <span id="interaction-date-hint" class="hint">تاریخ شمسی، مانند ۱۴۰۵/۰۱/۰۱</span>
                @if ($interactionOld && $errors->has('date'))<span class="danger-text">{{ $errors->first('date') }}</span>@endif
            </div>
            <div class="field">
                <label for="interaction-time">ساعت</label>
                <input id="interaction-time" name="time" type="text" inputmode="numeric" placeholder="۱۴:۳۰" autocomplete="off" value="{{ $interactionOld ? old('time') : '' }}" @if ($interactionOld && $errors->has('time')) aria-invalid="true" @endif required>
                @if ($interactionOld && $errors->has('time'))<span class="danger-text">{{ $errors->first('time') }}</span>@endif
            </div>
            <div class="field field--full">
                <label for="interaction-subject">موضوع <span class="muted">(اختیاری)</span></label>
                <input id="interaction-subject" name="subject" value="{{ $interactionOld ? old('subject') : '' }}" @if ($interactionOld && $errors->has('subject')) aria-invalid="true" @endif>
                @if ($interactionOld && $errors->has('subject'))<span class="danger-text">{{ $errors->first('subject') }}</span>@endif
            </div>
            <fieldset class="fieldset field--full">
                <legend>نتیجه</legend>
                <div class="choice-row">
                    @foreach (\App\Crm\Activity\ActivityLabels::OUTCOMES as $value => $label)
                        <label class="choice"><input type="radio" name="outcome" value="{{ $value }}" @checked(($interactionOld ? old('outcome', 'successful') : 'successful') === $value) required> {{ $label }}</label>
                    @endforeach
                </div>
                @if ($interactionOld && $errors->has('outcome'))<span class="danger-text">{{ $errors->first('outcome') }}</span>@endif
            </fieldset>
            <div class="field field--full">
                <label for="interaction-notes">یادداشت</label>
                <textarea id="interaction-notes" name="notes" @if ($interactionOld && $errors->has('notes')) aria-invalid="true" @endif>{{ $interactionOld ? old('notes') : '' }}</textarea>
                @if ($interactionOld && $errors->has('notes'))<span class="danger-text">{{ $errors->first('notes') }}</span>@endif
            </div>
            <div class="field field--full">
                <label for="interaction-next-action">اقدام بعدی <span class="muted">(اختیاری)</span></label>
                <input id="interaction-next-action" name="next_action" value="{{ $interactionOld ? old('next_action') : '' }}" @if ($interactionOld && $errors->has('next_action')) aria-invalid="true" @endif>
                @if ($interactionOld && $errors->has('next_action'))<span class="danger-text">{{ $errors->first('next_action') }}</span>@endif
            </div>
            <div class="field">
                <label for="interaction-next-kind">نوع اقدام بعدی</label>
                <select id="interaction-next-kind" name="next_kind" @if ($interactionOld && $errors->has('next_kind')) aria-invalid="true" @endif>
                    @foreach (\App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(($interactionOld ? old('next_kind', 'action') : 'action') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($interactionOld && $errors->has('next_kind'))<span class="danger-text">{{ $errors->first('next_kind') }}</span>@endif
            </div>
            <div class="field">
                <label for="interaction-next-date">تاریخ اقدام بعدی <span class="muted">(اختیاری)</span></label>
                <input id="interaction-next-date" name="next_date" type="text" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱" value="{{ $interactionOld ? old('next_date') : '' }}" @if ($interactionOld && $errors->has('next_date')) aria-invalid="true" @endif>
                @if ($interactionOld && $errors->has('next_date'))<span class="danger-text">{{ $errors->first('next_date') }}</span>@endif
            </div>
            <div class="field">
                <label for="interaction-next-time">ساعت اقدام بعدی <span class="muted">(اختیاری)</span></label>
                <input id="interaction-next-time" name="next_time" type="text" inputmode="numeric" placeholder="۱۴:۳۰" value="{{ $interactionOld ? old('next_time') : '' }}" @if ($interactionOld && $errors->has('next_time')) aria-invalid="true" @endif>
                @if ($interactionOld && $errors->has('next_time'))<span class="danger-text">{{ $errors->first('next_time') }}</span>@endif
            </div>
            <fieldset class="fieldset field--full">
                <legend>اولویت</legend>
                <div class="choice-row">
                    @foreach (\App\Crm\Activity\ActivityLabels::PRIORITIES as $value => $label)
                        <label class="choice"><input type="radio" name="priority" value="{{ $value }}" @checked(($interactionOld ? old('priority', 'normal') : 'normal') === $value)> {{ $label }}</label>
                    @endforeach
                </div>
                @if ($interactionOld && $errors->has('priority'))<span class="danger-text">{{ $errors->first('priority') }}</span>@endif
            </fieldset>
            @if ($activity['canAssign'] && $activity['assignees']->isNotEmpty())
                <div class="field field--full">
                    <label for="interaction-performer">مسئول ثبت تعامل <span class="muted">(اختیاری؛ در حالت پیش‌فرض شما)</span></label>
                    <select id="interaction-performer" name="user_id">
                        <option value="">مسئول پیش‌فرض</option>
                        @foreach ($activity['assignees'] as $assignee)
                            <option value="{{ $assignee->id }}" @selected((string) ($interactionOld ? old('user_id') : '') === (string) $assignee->id)>{{ $assignee->name }}</option>
                        @endforeach
                    </select>
                    @if ($interactionOld && $errors->has('user_id'))<span class="danger-text">{{ $errors->first('user_id') }}</span>@endif
                </div>
                <div class="field field--full">
                    <label for="interaction-assignee">مسئول پیگیری بعدی <span class="muted">(اختیاری)</span></label>
                    <select id="interaction-assignee" name="assigned_user_id">
                        <option value="">مسئول پیش‌فرض</option>
                        @foreach ($activity['assignees'] as $assignee)
                            <option value="{{ $assignee->id }}" @selected((string) ($interactionOld ? old('assigned_user_id') : '') === (string) $assignee->id)>{{ $assignee->name }}</option>
                        @endforeach
                    </select>
                    @if ($interactionOld && $errors->has('assigned_user_id'))<span class="danger-text">{{ $errors->first('assigned_user_id') }}</span>@endif
                </div>
            @endif
        </div>
        <div class="form-actions"><button type="submit">ثبت تعامل</button></div>
    </form>
</section>
