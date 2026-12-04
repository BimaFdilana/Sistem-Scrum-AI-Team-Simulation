{{-- Tab Database: diagram relasi, daftar tabel, struktur, dan contoh isi database demo (hanya-baca). --}}
@php
    $appTables = collect($tables)->reject(fn ($t) => $t['system']);
    $relationCount = $appTables->sum(fn ($t) => count($t['relations']));
    $base = route('projects.release.show', [$project, 'tab' => 'database']);
    $erdData = $appTables->values()->map(fn ($t) => [
        'name' => $t['name'],
        'rows' => $t['rows'],
        'columns' => collect($t['columns'])->map(fn ($c) => ['name' => $c['name'], 'type' => $c['type'], 'pk' => $c['pk'], 'fk' => $c['fk']])->values(),
    ]);
    $referencedBy = $selected
        ? collect($tables)->flatMap(fn ($t) => collect($t['relations'])->where('table', $selected['name'])->map(fn ($r) => $t['name'].'.'.$r['column']))
        : collect();
@endphp
<div class="db-tab">
    @if ($databaseError)
        <div class="form-alert" role="alert">{{ $databaseError }}</div>
    @elseif (! $databaseExists)
        <section class="empty-panel">
            <div class="panel-heading"><div><p class="section-kicker">DATABASE DEMO</p><h2>Database demo belum ada</h2></div></div>
            <p>Database dibuat saat demo dinyalakan pertama kali (migrasi dan seeder project). Buka tab <a class="text-link" href="{{ route('projects.release.show', $project) }}">Demo &amp; Rilis</a> lalu klik <strong>Jalankan demo</strong>.</p>
        </section>
    @else
        <section class="empty-panel db-summary">
            <div class="panel-heading">
                <div><p class="section-kicker">DATABASE DEMO · SQLITE · HANYA-BACA</p><h2>{{ $appTables->count() }} tabel aplikasi · {{ $relationCount }} relasi</h2></div>
                <span class="soft-badge">{{ number_format($databaseSize / 1024, 0, ',', '.') }} KB @if ($demo)· demo berjalan @endif</span>
            </div>
            <p>Isi database demo, bukan database produksi. Kolom rahasia (password, token) selalu disamarkan; tabel bawaan Laravel hanya ditampilkan strukturnya.</p>
        </section>

        <section class="empty-panel db-erd-panel">
            <div class="panel-heading">
                <div><p class="section-kicker">DIAGRAM RELASI (ERD)</p><h2>Relasi antar tabel</h2></div>
                <div class="db-erd-tools">
                    <button type="button" class="button button-ghost" data-erd="zoom-out" aria-label="Perkecil">−</button>
                    <button type="button" class="button button-ghost" data-erd="fit">Pas layar</button>
                    <button type="button" class="button button-ghost" data-erd="zoom-in" aria-label="Perbesar">+</button>
                    <button type="button" class="button button-ghost" data-erd="svg">Unduh SVG</button>
                    <button type="button" class="button button-ghost" data-erd="png">Unduh PNG</button>
                </div>
            </div>
            <p class="field-help">Geser kotak tabel untuk merapikan, geser area kosong untuk berpindah, gulir untuk zoom. Klik tabel untuk menyorot relasinya, klik dua kali untuk melihat isinya. 🔑 primary key · 🔗 foreign key.</p>
            <div class="db-erd" id="db-erd" data-project="{{ \Illuminate\Support\Str::slug($project->name) }}" data-table-url="{{ $base }}&amp;table=__TABLE__#db-detail" role="img" aria-label="Diagram relasi {{ $appTables->count() }} tabel">
                <svg xmlns="http://www.w3.org/2000/svg"></svg>
            </div>
            <script type="application/json" id="db-erd-data">{!! json_encode($erdData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        </section>

        <div class="db-grid">
            <section class="empty-panel db-list">
                <div class="panel-heading"><div><p class="section-kicker">TABEL</p><h2>Daftar tabel</h2></div></div>
                <input type="search" class="db-search" placeholder="Cari tabel…" aria-label="Cari tabel" data-db-search>
                <ul>
                    @foreach ($tables as $t)
                        <li data-db-item="{{ $t['name'] }}">
                            <a href="{{ $base }}&amp;table={{ urlencode($t['name']) }}#db-detail" @class(['is-active' => $selected && $selected['name'] === $t['name']])>
                                <span>{{ $t['name'] }} @if ($t['system'])<small class="db-tag">sistem</small>@endif</span>
                                <small>{{ number_format($t['rows'], 0, ',', '.') }} baris · {{ count($t['columns']) }} kolom</small>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="empty-panel db-detail" id="db-detail">
                @if (! $selected)
                    <div class="panel-heading"><div><p class="section-kicker">DETAIL</p><h2>Pilih tabel</h2></div></div>
                    <p>Pilih tabel di daftar atau klik dua kali kotak tabel di diagram untuk melihat struktur kolom dan contoh isinya.</p>
                @else
                    <div class="panel-heading">
                        <div><p class="section-kicker">DETAIL TABEL</p><h2>{{ $selected['name'] }}</h2></div>
                        <span class="soft-badge">{{ number_format($selected['rows'], 0, ',', '.') }} baris</span>
                    </div>

                    <h3 class="db-h3">Struktur kolom</h3>
                    <div class="db-table-wrap">
                        <table class="db-table">
                            <thead><tr><th>Kolom</th><th>Tipe</th><th>Wajib</th><th>Bawaan</th><th>Relasi</th></tr></thead>
                            <tbody>
                                @foreach ($selected['columns'] as $c)
                                    <tr>
                                        <td><code>{{ $c['name'] }}</code> @if ($c['pk'])<span title="Primary key">🔑</span>@endif @if ($c['secret'])<small class="db-tag">disamarkan</small>@endif</td>
                                        <td>{{ $c['type'] }}</td>
                                        <td>{{ $c['nullable'] ? 'tidak' : 'ya' }}</td>
                                        <td>{{ $c['default'] ?? '—' }}</td>
                                        <td>@if ($c['fk'])🔗 <a class="text-link" href="{{ $base }}&amp;table={{ urlencode($c['fk']['table']) }}#db-detail">{{ $c['fk']['table'] }}.{{ $c['fk']['column'] }}</a>@else — @endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($referencedBy->isNotEmpty())
                        <p class="field-help">Dirujuk oleh: {{ $referencedBy->implode(', ') }}</p>
                    @endif

                    <h3 class="db-h3">Contoh isi</h3>
                    @if ($rows['hidden'])
                        <p class="field-help">Tabel bawaan Laravel: isinya tidak ditampilkan.</p>
                    @elseif ($rows['total'] === 0)
                        <p class="field-help">Tabel ini masih kosong.</p>
                    @else
                        <div class="db-table-wrap">
                            <table class="db-table db-rows">
                                <thead><tr>@foreach ($rows['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @foreach ($rows['rows'] as $row)
                                        <tr>@foreach ($row as $value)<td @class(['is-null' => $value === null])>{{ $value ?? 'NULL' }}</td>@endforeach</tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($rows['pages'] > 1)
                            <nav class="db-pages" aria-label="Halaman isi tabel">
                                @if ($rows['page'] > 1)<a href="{{ $base }}&amp;table={{ urlencode($selected['name']) }}&amp;page={{ $rows['page'] - 1 }}#db-detail">← Sebelumnya</a>@else<span>← Sebelumnya</span>@endif
                                <span>Halaman {{ $rows['page'] }} dari {{ $rows['pages'] }}</span>
                                @if ($rows['page'] < $rows['pages'])<a href="{{ $base }}&amp;table={{ urlencode($selected['name']) }}&amp;page={{ $rows['page'] + 1 }}#db-detail">Berikutnya →</a>@else<span>Berikutnya →</span>@endif
                            </nav>
                        @endif
                    @endif
                @endif
            </section>
        </div>
        <script src="{{ asset('js/demo-erd.js') }}?v={{ filemtime(public_path('js/demo-erd.js')) }}"></script>
    @endif
</div>
