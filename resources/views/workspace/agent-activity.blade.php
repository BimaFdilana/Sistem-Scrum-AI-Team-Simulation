@extends('layouts.workspace', ['title' => 'Log activity · '.$agent['name'], 'breadcrumb' => 'Agent / Log activity'])

@section('content')
    @php($period = array_filter(['dari' => $from?->format('Y-m-d'), 'sampai' => $to?->format('Y-m-d')]))
    <section class="page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>ACTIVITY LOG</p>
            <h1>{{ $agent['name'] }}</h1>
            <p class="page-subtitle">Jejak kerja {{ $agent['name'] }} yang tercatat, diurutkan dari yang terbaru. Waktu dalam WIB.</p>
        </div>
        <div class="activity-heading-actions">
            <a class="button button-primary activity-back-link" href="{{ route('agents.activity.pdf', ['slug' => $agent['slug'], ...$period], false) }}">Export PDF</a>
            <a class="button button-secondary activity-back-link" href="{{ route('agents.index', [], false) }}">← Kembali ke Agent</a>
        </div>
    </section>

    <form class="activity-filter" method="GET" action="{{ route('agents.activity', ['slug' => $agent['slug']], false) }}">
        <label>Dari <input type="date" name="dari" value="{{ $period['dari'] ?? '' }}"></label>
        <label>Sampai <input type="date" name="sampai" value="{{ $period['sampai'] ?? '' }}"></label>
        <button class="button button-secondary activity-back-link" type="submit">Terapkan</button>
        @if ($period !== [])
            <a class="activity-filter-reset" href="{{ route('agents.activity', ['slug' => $agent['slug']], false) }}">Semua waktu</a>
        @endif
    </form>

    <section class="activity-panel">
        <p class="activity-note">
            @if ($agent['slug'] === 'scrum-master')
                Scrum Master tercatat saat merumuskan perintah PO, membagi story menjadi task, mengirim task ke developer, dan melaporkan hasil ke PO.
            @else
                Log berisi pesan yang dikirim {{ $agent['name'] }} selama eksekusi story, serta task yang pernah ditugaskan ke profil ini.
            @endif
            {{ $entries->total() }} entri{{ $period !== [] ? ' pada rentang ini' : '' }}.
        </p>
        @if ($entries->isEmpty())
            <div class="activity-empty">
                <h2>Belum ada aktivitas yang tercatat</h2>
                <p>Log akan muncul setelah {{ $agent['name'] }} ikut mengerjakan perintah atau story.</p>
            </div>
        @else
            <div class="activity-table-wrap">
                <table class="activity-table">
                    <thead>
                        <tr>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Jam (WIB)</th>
                            <th scope="col">Jenis</th>
                            <th scope="col">Isi log</th>
                            <th scope="col">Kepada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td class="activity-when">{{ $entry['at']->format('d/m/Y') }}</td>
                                <td class="activity-when">{{ $entry['at']->format('H:i') }}</td>
                                <td><span class="activity-kind">{{ $entry['kind'] }}</span></td>
                                <td>
                                    @if (mb_strlen($entry['text']) > 400)
                                        <details class="activity-more"><summary>{{ \Illuminate\Support\Str::limit($entry['text'], 400) }}</summary><p>{{ $entry['text'] }}</p></details>
                                    @else
                                        <strong>{{ $entry['text'] }}</strong>
                                    @endif
                                    @if ($entry['context'])
                                        <small>{{ $entry['context'] }}</small>
                                    @endif
                                </td>
                                <td>{{ $entry['recipient'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($entries->hasPages())
                <nav class="activity-pages" aria-label="Halaman log">
                    @if ($entries->onFirstPage())
                        <span>← Lebih baru</span>
                    @else
                        <a href="{{ $entries->previousPageUrl() }}">← Lebih baru</a>
                    @endif
                    <span>Halaman {{ $entries->currentPage() }} dari {{ $entries->lastPage() }}</span>
                    @if ($entries->hasMorePages())
                        <a href="{{ $entries->nextPageUrl() }}">Lebih lama →</a>
                    @else
                        <span>Lebih lama →</span>
                    @endif
                </nav>
            @endif
        @endif
    </section>
    <section class="activity-panel">
        <p class="section-kicker">REFINEMENT FIBONACCI</p>
        <h2>Aktivitas estimasi User Story</h2>
        <p class="activity-note">Log ini mencatat permintaan estimasi yang benar-benar dicoba ke profil agent; status membedakan hasil berhasil dan gagal.</p>
        @if ($estimationRuns->isEmpty())
            <div class="activity-empty">
                <h3>Belum ada aktivitas estimasi</h3>
                <p>Aktivitas muncul setelah Scrum Master meminta profil ini mengestimasi User Story.</p>
            </div>
        @else
            <div class="activity-table-wrap">
                <table class="activity-table">
                    <thead><tr><th scope="col">User Story</th><th scope="col">Putaran / hasil</th><th scope="col">Rationale</th><th scope="col">Waktu (WIB)</th></tr></thead>
                    <tbody>
                        @foreach ($estimationRuns as $agentRun)
                            @php($story = $agentRun->estimationRun->story)
                            <tr>
                                <td><strong>{{ $story->display_id }} · {{ $story->title }}</strong><small>Revisi {{ $agentRun->estimationRun->story_revision }} · Run #{{ $agentRun->story_estimation_run_id }}</small></td>
                                <td>Putaran {{ $agentRun->round }} · {{ $agentRun->status }}@if ($agentRun->estimate_points)<small>{{ $agentRun->estimate_points }} poin Fibonacci</small>@elseif ($agentRun->error_code)<small>{{ $agentRun->error_code }}</small>@endif</td>
                                <td>{{ $agentRun->rationale ?: 'Belum ada hasil yang dapat disimpan.' }}</td>
                                <td>{{ ($agentRun->completed_at ?: $agentRun->started_at)?->copy()->timezone(\App\Support\Agents\AgentActivityLog::ZONE)->format('d/m/Y H:i') ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
