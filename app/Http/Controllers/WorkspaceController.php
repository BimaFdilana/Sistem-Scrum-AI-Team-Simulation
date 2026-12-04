<?php

namespace App\Http\Controllers;

use App\Models\ExecutionMessage;
use App\Models\ExecutionRun;
use App\Models\PermissionRequest;
use App\Models\Project;
use App\Models\Story;
use App\Services\AiStatusService;
use App\Services\ScrumMasterClient;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function dashboard(ScrumMasterClient $hermes): View
    {
        $stories = Story::query()
            ->with(['project', 'actor', 'executionRuns.tasks'])
            ->latest('id')
            ->get();

        $accepted = $stories->filter(fn ($story) => $story->isAccepted())->count();

        $activeRuns = Schema::hasTable('execution_runs')
            ? ExecutionRun::query()
                ->whereIn('status', ['QUEUED', 'BREAKDOWN', 'AWAITING_PERMISSION', 'EXECUTING', 'REVIEWING', 'QA_REVIEW', 'MERGING'])
                ->count()
            : 0;

        $pendingPermissions = Schema::hasTable('permission_requests')
            ? PermissionRequest::query()->where('status', 'PENDING')->count()
            : 0;

        $activities = Schema::hasTable('execution_messages')
            ? ExecutionMessage::query()
                ->with('run.story')
                ->latest('id')
                ->limit(8)
                ->get()
            : collect();

        return view('workspace.dashboard', [
            'agents' => config('agents.profiles'),
            'hermesConnected' => $hermes->isAvailable(),
            'boardStories' => $stories,
            'stats' => [
                'projects' => Project::query()->count(),
                'stories' => $stories->count(),
                'accepted' => $accepted,
                'active_runs' => $activeRuns,
                'pending_permissions' => $pendingPermissions,
                'points' => (int) $stories->sum('estimate_points'),
            ],
            'activities' => $activities,
            'activePage' => 'dashboard',
        ]);
    }

    public function agents(AiStatusService $status): View
    {
        return view('workspace.agents', [
            'agents' => config('agents.profiles'),
            'agentStatus' => $status->agents(),
            'activePage' => 'agents',
        ]);
    }
}
