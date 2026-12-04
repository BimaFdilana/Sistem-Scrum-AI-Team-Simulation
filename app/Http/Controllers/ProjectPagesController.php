<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\Demo\DemoContents;
use App\Support\Demo\DemoDatabaseInspector;
use App\Support\Demo\DemoServerManager;
use App\Support\Execution\ProjectRuns;
use App\Support\Release\ReleaseManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Halaman per project di sidebar: Eksekusi, Demo & Rilis, Pengaturan Project. */
class ProjectPagesController extends Controller
{
    public function executions(Request $request, Project $project): View
    {
        $all = ProjectRuns::for($project);
        $counts = collect(ProjectRuns::GROUPS)->map(fn ($label, $key) => $all->where('group', $key)->count());
        $filter = (string) $request->query('filter', $counts['decision'] > 0 ? 'decision' : 'all');
        if ($filter !== 'all' && ! array_key_exists($filter, ProjectRuns::GROUPS)) {
            $filter = 'all';
        }

        return view('projects.executions', [
            'project' => $project,
            'rows' => $filter === 'all' ? $all : $all->where('group', $filter)->values(),
            'counts' => $counts,
            'total' => $all->count(),
            'filter' => $filter,
            'activePage' => 'executions',
        ]);
    }

    public function release(Request $request, Project $project, DemoServerManager $demos, ReleaseManager $releases): View
    {
        if ($request->query('tab') === 'database') {
            return $this->database($request, $project, $demos);
        }

        $demo = $demos->runningFor($project);
        try {
            $release = $releases->status($project);
        } catch (\Throwable $exception) {
            $release = ['ready' => false, 'reason' => 'Status rilis tidak bisa dibaca: '.Str::limit($exception->getMessage(), 200), 'connected' => false, 'releases' => collect(), 'items' => [], 'blockers' => []];
        }

        return view('projects.release', [
            'project' => $project,
            'demo' => $demo,
            'demoUrl' => $demo ? $demos->url($demo, request()->getHost()) : null,
            'demoContents' => DemoContents::for($project),
            'release' => $release,
            'activePage' => 'release',
        ]);
    }

    /** Tab Database: struktur, diagram relasi, dan contoh isi database demo (hanya-baca). */
    private function database(Request $request, Project $project, DemoServerManager $demos): View
    {
        $inspector = DemoDatabaseInspector::for($project);
        $tables = [];
        $selected = null;
        $rows = null;
        $error = null;

        try {
            if ($inspector->exists()) {
                $tables = $inspector->tables();
                $selected = collect($tables)->firstWhere('name', (string) $request->query('table'));
                $rows = $selected ? $inspector->rows($selected['name'], max(1, (int) $request->query('page', 1))) : null;
            }
        } catch (\Throwable $exception) {
            $error = 'Database demo tidak bisa dibaca: '.Str::limit($exception->getMessage(), 200);
        }

        return view('projects.release', [
            'project' => $project,
            'tab' => 'database',
            'demo' => $demos->runningFor($project),
            'databaseExists' => $inspector->exists(),
            'databaseSize' => $inspector->sizeBytes(),
            'tables' => $tables,
            'selected' => $selected,
            'rows' => $rows,
            'databaseError' => $error,
            'activePage' => 'release',
        ]);
    }

    public function settings(Project $project): View
    {
        return view('projects.settings', [
            'project' => $project,
            'backlog' => $project->backlog,
            'activePage' => 'project-settings',
        ]);
    }
}
