<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActorController;
use App\Http\Controllers\AgentActivityController;
use App\Http\Controllers\AiModelController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ChatCommandController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\ExecutionController;
use App\Http\Controllers\GithubSettingsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionRequestController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDownloadController;
use App\Http\Controllers\ProjectPagesController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\SprintController;
use App\Http\Controllers\SprintReviewReportController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\StoryEstimationController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/chat/messages', [ChatController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('chat.messages.store');
    Route::post('/chat/commands', [ChatCommandController::class, 'store'])->middleware('throttle:6,1')->name('chat.commands.store');
    Route::get('/chat/commands/{run}', [ChatCommandController::class, 'status'])->name('chat.commands.status');
    Route::post('/chat/commands/{run}/stop', [ChatCommandController::class, 'stop'])->middleware('throttle:10,1')->name('chat.commands.stop');
    Route::post('/chat/commands/{command}/confirm', [ChatCommandController::class, 'confirm'])->middleware('throttle:10,1')->name('chat.commands.confirm');
    Route::post('/chat/commands/{command}/cancel', [ChatCommandController::class, 'cancel'])->name('chat.commands.cancel');
    Route::post('/chat/commands/{command}/rethink', [ChatCommandController::class, 'rethink'])->middleware('throttle:6,1')->name('chat.commands.rethink');
    Route::get('/chat/commands/{command}/phase', [ChatCommandController::class, 'phase'])->name('chat.commands.phase');
    Route::get('/agents', [WorkspaceController::class, 'agents'])->name('agents.index');
    // Halaman AI Model: login akun Google untuk Antigravity CLI, model global
    // dan per peran, uji koneksi. URL lama /ai-providers diarahkan ke sini.
    Route::redirect('/ai-providers', '/ai-model');
    Route::get('/ai-model', [AiModelController::class, 'index'])->name('ai-model.index');
    Route::post('/ai-model/models', [AiModelController::class, 'updateModels'])->middleware('throttle:20,1,ai-model-models-update|')->name('ai-model.models.update');
    Route::post('/ai-model/models/refresh', [AiModelController::class, 'refreshModels'])->middleware('throttle:6,1,ai-model-models-refresh|')->name('ai-model.models.refresh');
    Route::get('/ai-model/quota', [AiModelController::class, 'quota'])->middleware('throttle:20,1,ai-model-quota|')->name('ai-model.quota');
    Route::get('/ai-model/server', [AiModelController::class, 'serverMetrics'])->middleware('throttle:60,1,ai-model-server|')->name('ai-model.server');
    Route::post('/ai-model/test', [AiModelController::class, 'test'])->middleware('throttle:6,1,ai-model-test|')->name('ai-model.test');
    Route::post('/ai-model/login', [AiModelController::class, 'startLogin'])->middleware('throttle:6,1,ai-model-login|')->name('ai-model.login');
    Route::post('/ai-model/logout', [AiModelController::class, 'startLogout'])->middleware('throttle:6,1,ai-model-logout|')->name('ai-model.logout');
    Route::get('/ai-model/session/{session}', [AiModelController::class, 'sessionState'])->middleware('throttle:120,1,ai-model-session|')->name('ai-model.session');
    Route::post('/ai-model/session/{session}/code', [AiModelController::class, 'submitCode'])->middleware('throttle:10,1,ai-model-session-code|')->name('ai-model.session.code');
    Route::get('/settings/github', [GithubSettingsController::class, 'edit'])->name('settings.github.edit');
    Route::post('/settings/github', [GithubSettingsController::class, 'update'])->middleware('throttle:10,1')->name('settings.github.update');
    Route::post('/settings/github/test', [GithubSettingsController::class, 'test'])->middleware('throttle:10,1')->name('settings.github.test');
    Route::post('/settings/github/disconnect', [GithubSettingsController::class, 'disconnect'])->name('settings.github.disconnect');
    Route::get('/agents/{slug}/activity', [AgentActivityController::class, 'show'])->name('agents.activity');
    Route::get('/agents/{slug}/activity/pdf', [AgentActivityController::class, 'pdf'])->middleware('throttle:10,1')->name('agents.activity.pdf');
    Route::get('/agents/{slug}/chat', [ChatController::class, 'profileChat'])->name('agents.chat');
    Route::post('/agents/{slug}/chat/messages', [ChatController::class, 'storeForProfile'])
        ->middleware('throttle:30,1')
        ->name('agents.chat.messages.store');
    Route::resource('actors', ActorController::class)->except(['show']);
    Route::resource('projects', ProjectController::class)->only(['index', 'create', 'store', 'show']);
    Route::get('/projects/{project}/eksekusi', [ProjectPagesController::class, 'executions'])->name('projects.executions.index');
    Route::get('/projects/{project}/demo-rilis', [ProjectPagesController::class, 'release'])->name('projects.release.show');
    Route::post('/projects/{project}/rilis/satukan', [ReleaseController::class, 'unify'])->middleware('throttle:6,1')->name('projects.release.unify');
    Route::post('/projects/{project}/rilis/kirim', [ReleaseController::class, 'push'])->middleware('throttle:6,1')->name('projects.release.push');
    Route::get('/projects/{project}/pengaturan', [ProjectPagesController::class, 'settings'])->name('projects.settings.show');
    Route::put('/projects/{project}/test-command', [ProjectController::class, 'updateTestCommand'])->name('projects.test-command.update');
    Route::get('/projects/{project}/stories', [StoryController::class, 'index'])->name('projects.stories.index');
    Route::get('/projects/{project}/sprint-backlog', [StoryController::class, 'index'])->name('projects.sprint-backlog.index');
    Route::put('/projects/{project}/backlog', [StoryController::class, 'updateBacklog'])->name('projects.backlog.update');
    Route::get('/sprints/{sprint}/stories/create', [StoryController::class, 'createForSprint'])->name('sprints.stories.create');
    Route::post('/sprints/{sprint}/stories', [StoryController::class, 'storeForSprint'])->name('sprints.stories.store');
    Route::post('/stories/{story}/estimation-runs', [StoryEstimationController::class, 'store'])->middleware('throttle:6,1')->name('stories.estimations.store');
    Route::post('/stories/{story}/re-estimate', [StoryEstimationController::class, 'reestimate'])->middleware('throttle:6,1')->name('stories.estimations.reestimate');
    Route::post('/stories/{story}/estimation-runs/{run}/retry', [StoryEstimationController::class, 'retry'])->middleware('throttle:6,1')->name('stories.estimations.retry');
    Route::post('/stories/{story}/estimation-runs/{run}/agents/{agentRun}/retry', [StoryEstimationController::class, 'retryAgent'])->middleware('throttle:6,1')->name('stories.estimations.agents.retry');
    Route::get('/stories/{story}/discussion', [StoryEstimationController::class, 'discussion'])->name('stories.discussion.show');
    Route::get('/stories/{story}/estimation-runs/{run}/status', [StoryEstimationController::class, 'status'])->name('stories.estimations.status');
    Route::post('/stories/{story}/estimation-runs/{run}/report', [StoryEstimationController::class, 'report'])->name('stories.estimations.report');
    Route::post('/stories/{story}/estimation-runs/{run}/cancel', [StoryEstimationController::class, 'cancel'])->name('stories.estimations.cancel');
    Route::post('/stories/{story}/executions', [ExecutionController::class, 'store'])->middleware('throttle:6,1')->name('stories.executions.store');
    Route::get('/stories/{story}/executions/{run}', [ExecutionController::class, 'show'])->name('stories.executions.show');
    Route::get('/workspace/activity/active', [ActivityController::class, 'active'])->middleware('throttle:activity')->name('activity.active');
    Route::post('/stories/{story}/executions/{run}/resume', [ExecutionController::class, 'resume'])->middleware('throttle:6,1')->name('stories.executions.resume');
    Route::post('/stories/{story}/executions/{run}/accept', [ExecutionController::class, 'accept'])->name('stories.executions.accept');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    // Halaman "Accepted" dilebur ke halaman eksekusi: izin disetujui di sana.
    Route::get('/accepted', fn () => redirect()->route('dashboard'))->name('accepted.index');
    Route::post('/accepted/{permissionRequest}/approve', [PermissionRequestController::class, 'approve'])->name('accepted.approve');
    Route::post('/accepted/{permissionRequest}/reject', [PermissionRequestController::class, 'reject'])->name('accepted.reject');
    Route::post('/accepted/{permissionRequest}/cancel', [PermissionRequestController::class, 'cancel'])->name('accepted.cancel');
    Route::post('/projects/{project}/demo/start', [DemoController::class, 'start'])->middleware('throttle:6,1')->name('projects.demo.start');
    Route::post('/projects/{project}/demo/stop', [DemoController::class, 'stop'])->name('projects.demo.stop');
    Route::get('/projects/{project}/demo/status', [DemoController::class, 'status'])->name('projects.demo.status');
    Route::post('/projects/{project}/demo/rebuild-assets', [DemoController::class, 'rebuildAssets'])->middleware('throttle:6,1')->name('projects.demo.rebuild');
    Route::get('/projects/{project}/download', [ProjectDownloadController::class, 'download'])->name('projects.download');
    Route::get('/stories/{story}/tasks', [TaskController::class, 'index'])->name('stories.tasks.index');
    Route::get('/stories/{story}/tasks/create', [TaskController::class, 'create'])->name('stories.tasks.create');
    Route::post('/stories/{story}/tasks', [TaskController::class, 'store'])->name('stories.tasks.store');
    Route::get('/stories/{story}/edit', [StoryController::class, 'edit'])->name('stories.edit');
    Route::patch('/stories/{story}', [StoryController::class, 'update'])->name('stories.update');
    Route::get('/projects/{project}/sprints', [SprintController::class, 'index'])->name('projects.sprints.index');
    Route::get('/projects/{project}/sprints/create', [SprintController::class, 'create'])->name('projects.sprints.create');
    Route::post('/projects/{project}/sprints', [SprintController::class, 'store'])->name('projects.sprints.store');
    Route::get('/sprints/{sprint}', [SprintController::class, 'show'])->name('sprints.show');
    Route::patch('/sprints/{sprint}', [SprintController::class, 'update'])->name('sprints.update');
    Route::put('/sprints/{sprint}/scope', [SprintController::class, 'updateScope'])->name('sprints.scope.update');
    Route::post('/sprints/{sprint}/approve-scope', [SprintController::class, 'approveScope'])->name('sprints.scope.approve');
    Route::post('/sprints/{sprint}/reopen', [SprintController::class, 'reopen'])->name('sprints.reopen');
    Route::get('/sprints/{sprint}/laporan-review', [SprintReviewReportController::class, 'edit'])->name('sprints.review-report.edit');
    Route::post('/sprints/{sprint}/laporan-review', [SprintReviewReportController::class, 'download'])->middleware('throttle:20,1')->name('sprints.review-report.download');
    Route::post('/sprints/{sprint}/laporan-review/temuan-ai', [SprintReviewReportController::class, 'draftFindings'])->middleware('throttle:6,1')->name('sprints.review-report.findings');
    Route::post('/sprints/{sprint}/start', [SprintController::class, 'start'])->name('sprints.start');
    Route::post('/sprints/{sprint}/generate-goal', [SprintController::class, 'generateGoal'])->name('sprints.goal.generate');
});
