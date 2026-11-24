<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Story yang run terakhirnya dihentikan paksa PO tetapi belum diputuskan
     * ditutup GAGAL, sama seperti yang kini dilakukan ExecutionStopper.
     */
    public function up(): void
    {
        $latestRuns = DB::table('execution_runs')
            ->selectRaw('story_id, max(id) as last_id')
            ->groupBy('story_id');

        DB::table('execution_runs as runs')
            ->joinSub($latestRuns, 'latest', fn ($join) => $join->on('latest.last_id', '=', 'runs.id'))
            ->join('stories', 'stories.id', '=', 'runs.story_id')
            ->where('runs.error_code', 'STOPPED_BY_PO')
            ->whereNull('stories.acceptance_status')
            ->select('runs.id as run_id', 'runs.story_id', 'runs.completed_at')
            ->get()
            ->each(fn (object $row) => DB::table('stories')->where('id', $row->story_id)->whereNull('acceptance_status')->update([
                'acceptance_status' => 'GAGAL',
                'accepted_execution_run_id' => $row->run_id,
                'accepted_at' => $row->completed_at ?? now(),
            ]));
    }

    public function down(): void
    {
        // Data keputusan tidak dikembalikan.
    }
};
