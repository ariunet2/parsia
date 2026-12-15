<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

final class ActivityAudit
{
    public static function record(string $event, ?string $entityType = null, ?int $entityId = null, ?int $actorId = null): void
    {
        // Allow setup and migration commands to run before the additive table exists.
        if (! Schema::hasTable('activity_logs')) {
            return;
        }

        ActivityLog::query()->create([
            'actor_id' => $actorId ?? Auth::id(),
            'event' => $event,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'occurred_at' => now(),
            'metadata' => (object) [],
        ]);
    }
}
