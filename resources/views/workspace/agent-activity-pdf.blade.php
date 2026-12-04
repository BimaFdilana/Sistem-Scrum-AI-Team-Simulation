<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 22mm 14mm 18mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1f2a30; line-height: 1.45; }
        header.doc { border-bottom: 2px solid #0d8a63; padding-bottom: 8px; margin-bottom: 12px; }
        header.doc .brand { color: #0d8a63; font-size: 7.5pt; font-weight: bold; letter-spacing: 1.2px; }
        header.doc h1 { margin: 3px 0 4px; font-size: 16pt; }
        .meta { width: 100%; border-collapse: collapse; font-size: 8pt; color: #4e5f65; }
        .meta td { padding: 1px 12px 1px 0; vertical-align: top; }
        .meta strong { color: #1f2a30; }
        h2.agent { margin: 16px 0 2px; font-size: 12.5pt; color: #172226; }
        .agent-sub { margin: 0 0 7px; color: #4e5f65; font-size: 8pt; }
        h3 { margin: 12px 0 5px; font-size: 9.5pt; color: #0a6b4d; }
        table.log { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.log thead { display: table-header-group; }
        table.log th { background: #e9f4ef; color: #0a6b4d; font-size: 7.5pt; text-transform: uppercase; letter-spacing: .4px; text-align: left; padding: 5px 6px; border-bottom: 1px solid #b9dccd; }
        table.log td { padding: 5px 6px; border-bottom: 1px solid #e3e8ea; vertical-align: top; word-wrap: break-word; }
        .no { width: 5%; color: #7d8d93; text-align: right; }
        .tgl { width: 9%; white-space: nowrap; }
        .jam { width: 6%; white-space: nowrap; }
        .jenis { width: 10%; }
        .kepada { width: 11%; }
        .ctx { display: block; margin-top: 2px; color: #7d8d93; font-size: 7.5pt; }
        .kind { display: inline-block; padding: 1px 5px; border: 1px solid #b9dccd; border-radius: 6px; font-size: 7pt; color: #0a6b4d; }
        .empty { padding: 10px; border: 1px dashed #c5ced2; color: #7d8d93; text-align: center; }
        .note { margin: 6px 0 0; padding: 6px 8px; background: #fff7e6; border: 1px solid #ecd9a8; color: #7a5a10; font-size: 7.5pt; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <header class="doc">
        <div class="brand">SCRUMSPACE · AGENT TEAM</div>
        <h1>{{ $title }}</h1>
        <table class="meta">
            <tr>
                <td>Periode: <strong>{{ $from || $to ? ($from?->translatedFormat('d M Y') ?? 'awal').' s.d. '.($to?->translatedFormat('d M Y') ?? 'sekarang') : 'Semua waktu' }}</strong></td>
                <td>Dibuat: <strong>{{ $generatedAt->format('d/m/Y H:i') }} WIB</strong></td>
                @if ($generatedBy)
                    <td>Oleh: <strong>{{ $generatedBy }}</strong></td>
                @endif
                <td>Agent: <strong>{{ $sections->count() }}</strong> · Entri: <strong>{{ $sections->sum(fn ($s) => $s['entries']->count()) }}</strong></td>
            </tr>
        </table>
    </header>

    @foreach ($sections as $index => $section)
        @php($agent = $section['agent'])
        <section @class(['page-break' => $index > 0])>
            <h2 class="agent">{{ $agent['name'] }}</h2>
            <p class="agent-sub">{{ $agent['role'] }} · {{ $section['entries']->count() }} entri aktivitas · {{ $section['estimations']->count() }} estimasi</p>

            <h3>Aktivitas</h3>
            @if ($section['entries']->isEmpty())
                <div class="empty">Belum ada aktivitas yang tercatat pada periode ini.</div>
            @else
                <table class="log">
                    <thead>
                        <tr><th class="no">No</th><th class="tgl">Tanggal</th><th class="jam">Jam</th><th class="jenis">Jenis</th><th>Isi log</th><th class="kepada">Kepada</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($section['entries'] as $i => $entry)
                            <tr>
                                <td class="no">{{ $i + 1 }}</td>
                                <td class="tgl">{{ $entry['at']->format('d/m/Y') }}</td>
                                <td class="jam">{{ $entry['at']->format('H:i') }}</td>
                                <td class="jenis"><span class="kind">{{ $entry['kind'] }}</span></td>
                                <td>{{ \Illuminate\Support\Str::limit($entry['text'], 1500) }}@if ($entry['context'])<span class="ctx">{{ $entry['context'] }}</span>@endif</td>
                                <td class="kepada">{{ $entry['recipient'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($section['truncated'])
                    <p class="note">Hanya {{ $section['entries']->count() }} entri terbaru yang dimuat. Persempit rentang tanggal (filter Dari/Sampai di halaman Log activity) untuk melihat entri yang lebih lama.</p>
                @endif
            @endif

            @if ($section['estimations']->isNotEmpty())
                <h3>Estimasi User Story</h3>
                <table class="log">
                    <thead>
                        <tr><th class="no">No</th><th class="tgl">Waktu</th><th style="width:28%">User Story</th><th style="width:16%">Hasil</th><th>Rationale</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($section['estimations'] as $i => $run)
                            @php($story = $run->estimationRun?->story)
                            <tr>
                                <td class="no">{{ $i + 1 }}</td>
                                <td class="tgl">{{ ($run->completed_at ?: $run->started_at ?: $run->created_at)?->copy()->timezone(\App\Support\Agents\AgentActivityLog::ZONE)->format('d/m/Y H:i') }}</td>
                                <td>{{ $story ? $story->display_id.' · '.$story->title : '—' }}@if ($story?->project)<span class="ctx">{{ $story->project->name }}</span>@endif</td>
                                <td>Putaran {{ $run->round }} · {{ $run->status }}@if ($run->estimate_points)<span class="ctx">{{ $run->estimate_points }} poin</span>@elseif ($run->error_code)<span class="ctx">{{ $run->error_code }}</span>@endif</td>
                                <td>{{ \Illuminate\Support\Str::limit((string) ($run->rationale ?: 'Belum ada hasil yang dapat disimpan.'), 800) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($section['estimationsTruncated'] ?? false)
                    <p class="note">Hanya {{ $section['estimations']->count() }} estimasi terbaru yang dimuat. Persempit rentang tanggal untuk melihat sisanya.</p>
                @endif
            @endif
        </section>
    @endforeach
</body>
</html>
