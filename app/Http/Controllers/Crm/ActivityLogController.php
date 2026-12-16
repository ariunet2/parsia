<?php

namespace App\Http\Controllers\Crm;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user !== null && $user->roles()->where('key', 'executive')->exists(), 403);

        $input = $request->query('q');
        $search = is_string($input) ? mb_substr(trim($input), 0, 100) : '';
        $eventLabels = __('activity_history.events');
        $entityLabels = __('activity_history.entities');

        $activityLogs = ActivityLog::query()
            ->with('actor:id,name')
            ->when($search !== '', function ($query) use ($search, $eventLabels, $entityLabels) {
                $matchingKeys = fn (array $labels) => array_keys(array_filter(
                    $labels, fn (string $label) => mb_stripos($label, $search) !== false,
                ));
                $literal = addcslashes($search, '\\%_');

                $query->where(function ($query) use ($literal, $eventLabels, $entityLabels, $matchingKeys) {
                    $query->whereLike('event', "%{$literal}%")
                        ->orWhereIn('event', $matchingKeys($eventLabels))
                        ->orWhereIn('entity_type', $matchingKeys($entityLabels))
                        ->orWhereHas('actor', fn ($actor) => $actor->whereLike('name', "%{$literal}%"));
                });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('crm.activity-history.index', compact('activityLogs', 'search', 'eventLabels', 'entityLabels'));
    }
}
