<?php

namespace App\Http\Controllers;

use App\Support\Agents\AgentActivityLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AgentActivityController extends Controller
{
    private const PER_PAGE = 50;

    public function show(Request $request, AgentActivityLog $log, string $slug): View
    {
        $agent = $log->agent($slug);
        abort_unless($agent, 404);
        [$from, $to] = $this->period($request);

        $entries = $log->entries($agent, $from, $to);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            $entries->forPage($page, self::PER_PAGE)->values(),
            $entries->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('workspace.agent-activity', [
            'agent' => $agent,
            'entries' => $paginator,
            'estimationRuns' => $log->estimations($agent, $from, $to),
            'from' => $from,
            'to' => $to,
            'activePage' => 'agent-activity',
        ]);
    }

    /** Log aktivitas satu agent, atau semua agent bila slug = "semua", sebagai PDF. */
    public function pdf(Request $request, AgentActivityLog $log, string $slug): Response
    {
        $agents = $slug === 'semua'
            ? collect(config('agents.profiles'))
            : collect([$log->agent($slug)])->filter();
        abort_if($agents->isEmpty(), 404);
        [$from, $to] = $this->period($request);

        // dompdf berat untuk tabel panjang: jatah baris satu file dibagi rata ke tiap agent.
        $perAgent = intdiv(AgentActivityLog::PDF_LIMIT, $agents->count());
        $estimationLimit = intdiv($perAgent, 4);
        $sections = $agents->map(function (array $agent) use ($log, $from, $to, $perAgent, $estimationLimit) {
            $entries = $log->entries($agent, $from, $to, $perAgent + 1);
            $estimations = $log->estimations($agent, $from, $to);

            return [
                'agent' => $agent,
                'entries' => $entries->take($perAgent),
                'truncated' => $entries->count() > $perAgent,
                'estimations' => $estimations->take($estimationLimit),
                'estimationsTruncated' => $estimations->count() > $estimationLimit,
            ];
        })->values();

        @ini_set('memory_limit', '512M');
        @set_time_limit(55);

        $name = 'log-aktivitas-'.($slug === 'semua' ? 'tim-agent' : $slug)
            .($from ? '-'.$from->format('Ymd') : '').($to ? '-sd-'.$to->format('Ymd') : '')
            .'-'.now(AgentActivityLog::ZONE)->format('Ymd-His').'.pdf';

        $title = $slug === 'semua' ? 'Log Aktivitas Tim Agent' : 'Log Aktivitas '.$agents->first()['name'];
        $pdf = Pdf::loadView('workspace.agent-activity-pdf', [
            'title' => $title,
            'sections' => $sections,
            'from' => $from,
            'to' => $to,
            'generatedAt' => now(AgentActivityLog::ZONE),
            'generatedBy' => $request->user()?->name,
            'log' => $log,
        ])->setPaper('a4', 'landscape');

        // Nomor halaman di kaki setiap halaman.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 130, $canvas->get_height() - 30, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.49, 0.55, 0.58]);
        $canvas->page_text(40, $canvas->get_height() - 30, 'ScrumSpace · '.$title, $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.49, 0.55, 0.58]);

        return $pdf->download(Str::lower($name));
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    private function period(Request $request): array
    {
        $validated = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $parse = fn (?string $date) => $date ? CarbonImmutable::createFromFormat('Y-m-d', $date, AgentActivityLog::ZONE)->startOfDay() : null;
        $from = $parse($validated['dari'] ?? null);
        $to = $parse($validated['sampai'] ?? null);

        // Rentang terbalik (sampai sebelum dari) dibalik saja, bukan ditolak.
        return $from && $to && $from->greaterThan($to) ? [$to, $from] : [$from, $to];
    }
}
