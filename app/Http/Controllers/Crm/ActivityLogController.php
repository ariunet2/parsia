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

        $activityLogs = ActivityLog::query()
            ->with('actor:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('crm.activity-history.index', compact('activityLogs'));
    }
}
