@extends('layouts.workspace', ['title' => 'Agent', 'breadcrumb' => 'Agent'])

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>AI AGENT DIRECTORY</p>
            <h1>Agent team</h1>
            <p class="page-subtitle">Pilih profil untuk konsultasi sesuai perannya. Chat tidak mengubah source code atau menjalankan task; eksekusi tetap terkunci sampai isolasi workspace diverifikasi.</p>
        </div>
        <div class="activity-heading-actions">
            <span class="count-pill">{{ count($agents) }} agents</span>
            <a class="button button-primary activity-back-link" href="{{ route('agents.activity.pdf', ['slug' => 'semua'], false) }}">Export semua log (PDF)</a>
        </div>
    </section>

    <section class="agent-directory-list">
        @foreach ($agents as $agent)
            @php($st = $agentStatus[$agent['slug']] ?? ['connected' => false, 'model' => null, 'provider' => null, 'reason' => null])
            @php($chatUrl = $agent['slug'] === 'scrum-master' ? route('chat.index', [], false) : null)
            @php($activityUrl = route('agents.activity', ['slug' => $agent['slug']], false))
            <article class="directory-row">
                @php($avatarFile = 'avatars/'.$agent['slug'].'.svg')
                @if (file_exists(public_path($avatarFile)))
                    <img class="agent-avatar" src="{{ asset($avatarFile) }}" alt="" width="44" height="44" loading="lazy">
                @else
                    <span class="agent-avatar avatar-{{ $agent['tone'] }}">{{ $agent['initials'] }}</span>
                @endif
                <div class="directory-main">
                    <h2>{{ $agent['name'] }}</h2>
                    <p>{{ $agent['description'] }}</p>
                    @if ($st['connected'] && $st['provider'] && $st['model'])
                        <p><small>via {{ $st['provider'] }} · {{ $st['model'] }}</small></p>
                    @elseif ($st['reason'])
                        <p><small>{{ $st['reason'] }}</small></p>
                    @endif
                </div>
                <div class="directory-role"><span>{{ $agent['role'] }}</span></div>
                <span class="agent-status"><i></i>{{ $agent['slug'] === 'scrum-master' ? ($st['connected'] ? 'Chat aktif' : 'Belum terhubung') : ($st['connected'] ? 'Siap dipanggil Scrum Master' : 'Belum terhubung') }}</span>
                <div class="directory-actions">
                    @if ($chatUrl)
                        <a class="button button-primary" href="{{ $chatUrl }}">Chat dengan Scrum Master <span aria-hidden="true">→</span></a>
                    @else
                        <span class="button button-ghost" aria-label="Agent spesialis dikoordinasikan oleh Scrum Master">Dipanggil melalui Scrum Master</span>
                    @endif
                    {{-- Konfigurasi Agent per peran dihapus 3 Nov 2026: model
                         kini dipilih sekali untuk semua agent di halaman AI Providers. --}}
                    <a class="button button-secondary" href="{{ route('ai-model.index') }}">Model AI</a>
                    <a class="button button-secondary" href="{{ $activityUrl }}">Log activity</a>
                    <a class="button button-secondary" href="{{ route('agents.activity.pdf', ['slug' => $agent['slug']], false) }}">Export PDF</a>
                </div>
            </article>
        @endforeach
    </section>
@endsection
