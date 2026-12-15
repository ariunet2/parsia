# تصمیم‌های پیکربندی Codex

- CLI مبنا `0.176.0-alpha.10` است. تنظیمات در `.codex/config.toml` و نقش‌های مستقل در `.codex/agents/` تعریف شده‌اند. Codex لایهٔ پروژه را در محیط محلی مورد اعتماد بارگذاری می‌کند. مدل مدیر `gpt-6.2-sol` با `medium` و `service_tier = "default"` برای Standard است. هر چهار نقش `gpt-6-luna` با `high` دارند. جایگزین `gpt-6.2-sol` با `low` انتخاب موردی مدیر است.
- هر دو مدل در کاتالوگ نسخهٔ مبنا از V2 استفاده می‌کنند. `agents.max_depth` فقط در V1 اثر دارد و خاموش گذاشتن `features.multi_agent_v2` انتخاب V2 توسط مدل را خنثی نمی‌کند. ممنوعیت عامل تودرتو در `AGENTS.md` و دستور هر چهار نقش اعمال می‌شود. `agents.max_concurrent_threads_per_session = 4` سقف نشست‌های باز زیرعامل‌هاست. اجرای مالکیت فایل در Workspace مشترک بر عهدهٔ مدیر و عامل‌هاست.
- `model_auto_compact_token_limit = 80000` آستانهٔ اولیه برای فشرده‌سازی خودکار زمینه است. Compact دستی فقط در صورت نیاز انجام می‌شود. Checkpoint را با وضعیت فعلی، وظایف باز، فایل‌های تغییرکرده، تصمیم‌های ضروری و موانع به‌روز کنید و سپس از همان وضعیت ادامه دهید.
- Prompt Caching با پیشوند ثابت، قرار دادن داده‌های متغیر در انتهای پیام، استفادهٔ مجدد از نشست مرتبط و ارسال زمینهٔ حداقلی پشتیبانی می‌شود. این سیاست به رفتار بومی سرویس متکی است. شمار توکن کش‌شده فقط از شمارندهٔ واقعی همان اجرا نقل می‌شود.

[شِمای نسخهٔ مبنا](https://github.com/openai/codex/blob/rust-v0.176.0-alpha.10/codex-rs/core/config.schema.json) · [راهنمای Subagents](https://learn.chatgpt.com/docs/agent-configuration/subagents) · [راهنمای Prompt Caching](https://developers.openai.com/api/docs/guides/prompt-caching)
