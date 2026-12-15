<section class="panel" aria-labelledby="follow-up-form-title">
    <h2 id="follow-up-form-title">ایجاد پیگیری</h2>
    @php($followUpOld = old('_activity_form') === 'follow_up')
    @if (old('_activity_form') === 'follow_up' && $errors->any())
        <div class="errors" role="alert">
            <p>لطفاً موارد مشخص‌شده را بررسی کنید.</p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ route('crm.customers.follow-ups.store', $customer) }}">
        @csrf
        <input type="hidden" name="_activity_form" value="follow_up">
        <div class="form-grid">
            <div class="field field--full">
                <label for="follow-up-title">عنوان پیگیری</label>
                <input id="follow-up-title" name="title" value="{{ $followUpOld ? old('title') : '' }}" @if ($followUpOld && $errors->has('title')) aria-invalid="true" @endif required>
                @if ($followUpOld && $errors->has('title'))<span class="danger-text">{{ $errors->first('title') }}</span>@endif
            </div>
            <div class="field">
                <label for="follow-up-kind">نوع پیگیری</label>
                <select id="follow-up-kind" name="kind" @if ($followUpOld && $errors->has('kind')) aria-invalid="true" @endif required>
                    @foreach (\App\Crm\Activity\ActivityLabels::FOLLOW_UP_KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(($followUpOld ? old('kind', 'action') : 'action') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($followUpOld && $errors->has('kind'))<span class="danger-text">{{ $errors->first('kind') }}</span>@endif
            </div>
            <div class="field">
                <label for="follow-up-date">تاریخ</label>
                <input id="follow-up-date" name="date" type="text" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱" autocomplete="off" value="{{ $followUpOld ? old('date') : '' }}" @if ($followUpOld && $errors->has('date')) aria-invalid="true" @endif required>
                <span class="hint">تاریخ شمسی، مانند ۱۴۰۵/۰۱/۰۱</span>
                @if ($followUpOld && $errors->has('date'))<span class="danger-text">{{ $errors->first('date') }}</span>@endif
            </div>
            <div class="field">
                <label for="follow-up-time">ساعت</label>
                <input id="follow-up-time" name="time" type="text" inputmode="numeric" placeholder="۱۴:۳۰" autocomplete="off" value="{{ $followUpOld ? old('time') : '' }}" @if ($followUpOld && $errors->has('time')) aria-invalid="true" @endif required>
                @if ($followUpOld && $errors->has('time'))<span class="danger-text">{{ $errors->first('time') }}</span>@endif
            </div>
            <fieldset class="fieldset field--full">
                <legend>اولویت</legend>
                <div class="choice-row">
                    @foreach (\App\Crm\Activity\ActivityLabels::PRIORITIES as $value => $label)
                        <label class="choice"><input type="radio" name="priority" value="{{ $value }}" @checked(($followUpOld ? old('priority', 'normal') : 'normal') === $value)> {{ $label }}</label>
                    @endforeach
                </div>
                @if ($followUpOld && $errors->has('priority'))<span class="danger-text">{{ $errors->first('priority') }}</span>@endif
            </fieldset>
            @if ($activity['canAssign'] && $activity['assignees']->isNotEmpty())
                <div class="field field--full">
                    <label for="follow-up-assignee">مسئول پیگیری <span class="muted">(اختیاری)</span></label>
                    <select id="follow-up-assignee" name="assigned_user_id">
                        <option value="">مسئول پیش‌فرض</option>
                        @foreach ($activity['assignees'] as $assignee)
                            <option value="{{ $assignee->id }}" @selected((string) ($followUpOld ? old('assigned_user_id') : '') === (string) $assignee->id)>{{ $assignee->name }}</option>
                        @endforeach
                    </select>
                    @if ($followUpOld && $errors->has('assigned_user_id'))<span class="danger-text">{{ $errors->first('assigned_user_id') }}</span>@endif
                </div>
            @endif
        </div>
        <div class="form-actions"><button type="submit">ثبت پیگیری</button></div>
    </form>
</section>
