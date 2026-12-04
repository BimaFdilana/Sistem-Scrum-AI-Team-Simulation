@extends('layouts.workspace', ['title' => 'Demo & Rilis · '.$project->name, 'breadcrumb' => $project->name.' / Demo & Rilis'])

@section('content')
    @php($activeTab = $tab ?? 'demo')
    <section class="page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>DEMO &amp; RILIS</p>
            <h1>Demo &amp; Rilis {{ $project->name }}</h1>
            <p class="page-subtitle">Coba hasil kerja tim di demo, lalu satukan dan kirim ke GitHub sebagai satu project utuh.</p>
        </div>
    </section>

    <nav class="pj-tabbar" aria-label="Bagian Demo & Rilis">
        <a class="pj-tab {{ $activeTab === 'demo' ? 'is-active' : '' }}" href="{{ route('projects.release.show', $project) }}" @if ($activeTab === 'demo') aria-current="page" @endif>Demo &amp; Rilis</a>
        <a class="pj-tab {{ $activeTab === 'database' ? 'is-active' : '' }}" href="{{ route('projects.release.show', [$project, 'tab' => 'database']) }}" @if ($activeTab === 'database') aria-current="page" @endif>Database</a>
    </nav>

    @if ($activeTab === 'database')
        @include('projects.partials.database-panel')
    @else
        @if (session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
        @foreach (['demo', 'release'] as $errorKey)
            @error($errorKey)<div class="form-alert" role="alert">{{ $message }}</div>@enderror
        @endforeach

        @include('projects.partials.demo-panel')
        @includeIf('projects.partials.release-panel')
    @endif
@endsection
