<nav class="access-nav" aria-label="مدیریت دسترسی">
    <a href="{{ route('crm.admin.users.index') }}" @if ($current === 'users') aria-current="page" @endif>کاربران</a>
    <a href="{{ route('crm.admin.roles.index') }}" @if ($current === 'roles') aria-current="page" @endif>نقش‌ها و مجوزها</a>
</nav>
