@extends('layouts.workspace', ['title' => 'Laporan Review · '.$sprint->name, 'breadcrumb' => $project->name.' / Laporan Sprint Review'])

@section('content')
    @php
        $signers = array_pad(array_values($settings['penandatangan'] ?? []), \App\Support\Reports\SprintReviewReport::SIGNER_SLOTS, ['peran' => '', 'nama' => '', 'nomor' => '']);
        $findings = array_pad(array_values($settings['temuan'] ?? []), \App\Support\Reports\SprintReviewReport::FINDING_SLOTS, ['judul' => '', 'uraian' => '', 'tindak_lanjut' => '']);
    @endphp
    <section class="page-heading">
        <div>
            <a class="text-link" href="{{ route('projects.show', $project) }}#sprint-{{ $sprint->id }}">← Kembali ke Sprint Backlog</a>
            <p class="eyebrow"><span class="eyebrow-line"></span>LAPORAN SPRINT REVIEW</p>
            <h1>{{ $sprint->name }}</h1>
            <p class="page-subtitle">Daftar story ({{ $storyCount }}), status demo, ringkasan Acceptance Criteria, dan status item diisi otomatis dari data sprint. Lengkapi identitas dokumen dan penandatangan di bawah, lalu unduh sebagai Word. Isian disimpan untuk unduhan berikutnya.</p>
        </div>
    </section>

    @if (session('status'))<div class="success-banner" role="status">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="form-alert" role="alert">{{ session('error') }}</div>@endif
    @if ($errors->any())
        <div class="form-alert" role="alert">Periksa kembali isian: {{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('sprints.review-report.download', $sprint) }}" class="review-report-form">
        @csrf
        <section class="project-form-main review-report-panel">
            <div class="form-section-heading"><span class="form-step">1</span><div><h2>Identitas dokumen</h2><p>Berlaku untuk laporan semua sprint di project ini.</p></div></div>
            <div class="review-report-grid">
                <div class="field-group"><label for="rr-lampiran">Label lampiran</label><input id="rr-lampiran" name="lampiran" value="{{ old('lampiran', $settings['lampiran']) }}" maxlength="60" placeholder="LAMPIRAN B"></div>
                <div class="field-group"><label for="rr-header">Teks kepala halaman</label><input id="rr-header" name="header" value="{{ old('header', $settings['header']) }}" maxlength="120" placeholder="LAMPIRAN SKRIPSI"></div>
            </div>
            <div class="field-group"><label for="rr-nama">Nama aplikasi <span>*</span></label><input id="rr-nama" name="nama_aplikasi" value="{{ old('nama_aplikasi', $settings['nama_aplikasi']) }}" maxlength="300" required></div>
            <div class="field-group"><label for="rr-subjudul">Subjudul di kotak judul</label><input id="rr-subjudul" name="subjudul" value="{{ old('subjudul', $settings['subjudul']) }}" maxlength="200"></div>
            <div class="field-group"><label for="rr-peran">Peran terlibat</label><input id="rr-peran" name="peran_terlibat" value="{{ old('peran_terlibat', $settings['peran_terlibat']) }}" maxlength="300"></div>
            <div class="field-group"><label for="rr-footer">Teks kaki halaman <small>opsional</small></label><input id="rr-footer" name="footer" value="{{ old('footer', $settings['footer']) }}" maxlength="200" placeholder="mis. Implementasi Agile Scrum dalam Pengembangan Aplikasi …"></div>
        </section>

        <section class="project-form-main review-report-panel">
            <div class="form-section-heading"><span class="form-step">2</span><div><h2>Sesi review sprint ini</h2><p>Kosongkan ringkasan atau keputusan untuk memakai teks otomatis dari data sprint.</p></div></div>
            <div class="field-group"><label for="rr-tanggal">Tanggal pelaksanaan <span>*</span></label><input id="rr-tanggal" type="date" name="tanggal" value="{{ old('tanggal', $settings['tanggal']) }}" required></div>
            <div class="field-group"><label for="rr-ringkasan">1. Ringkasan hasil demonstrasi</label><textarea id="rr-ringkasan" name="ringkasan" rows="5" maxlength="5000">{{ old('ringkasan', $settings['ringkasan']) }}</textarea></div>

            <div class="review-report-ai" id="temuan">
                <p class="review-report-label">3. Temuan / masukan dan tindak lanjut <small>baris dengan judul kosong diabaikan</small></p>
                <p class="field-help">Jejak tercatat di sprint ini: {{ $traceCounts['perintah'] }} perintah PO lewat chat · {{ $traceCounts['story_baru'] }} story baru untuk sprint berikutnya · {{ $traceCounts['ditolak'] }} story ditolak · {{ $traceCounts['qa'] }} temuan penting QA.</p>
                @if ($hasTraces)
                    <button class="button button-ghost" type="submit"
                        formaction="{{ route('sprints.review-report.findings', $sprint) }}"
                        onclick="return handleConfirm(event, {title: 'Susun temuan dengan Scrum Master AI?', message: 'Fitur ini memakai token / kuota model AI Scrum Master (satu kali permintaan). Isian lain di form ikut disimpan, dan isian temuan di bawah akan DIGANTI dengan draf dari AI. Prosesnya bisa memakan waktu hingga satu menit.', confirmLabel: 'Ya, pakai kuota AI'})">✨ Susun dengan Scrum Master AI</button>
                    <p class="review-report-warning">⚠ Memakai token / kuota model AI Scrum Master setiap kali diklik.@if ($quota) Saat ini kuota model {{ $quota['model'] }} tercatat habis, jadi permintaan kemungkinan gagal.@endif</p>
                @else
                    <p class="field-help">Belum ada jejak untuk dirangkum AI. Isi temuan manual bila ada masukan dari sesi review.</p>
                @endif
            </div>
            @foreach ($findings as $i => $finding)
                <fieldset class="review-report-finding">
                    <legend>Temuan {{ $i + 1 }}</legend>
                    <input aria-label="Judul temuan {{ $i + 1 }}" name="temuan[{{ $i }}][judul]" value="{{ old("temuan.$i.judul", $finding['judul'] ?? '') }}" maxlength="200" placeholder="Judul temuan / masukan">
                    <textarea aria-label="Uraian kondisi temuan {{ $i + 1 }}" name="temuan[{{ $i }}][uraian]" rows="2" maxlength="2000" placeholder="Uraian kondisi">{{ old("temuan.$i.uraian", $finding['uraian'] ?? '') }}</textarea>
                    <textarea aria-label="Tindak lanjut temuan {{ $i + 1 }}" name="temuan[{{ $i }}][tindak_lanjut]" rows="2" maxlength="2000" placeholder="Tindak lanjut Scrum (mis. dirumuskan sebagai User Story baru di Sprint berikutnya)">{{ old("temuan.$i.tindak_lanjut", $finding['tindak_lanjut'] ?? '') }}</textarea>
                </fieldset>
            @endforeach

            <div class="field-group"><label for="rr-catatan">6. Catatan Product Owner</label><textarea id="rr-catatan" name="catatan_po" rows="3" maxlength="3000">{{ old('catatan_po', $settings['catatan_po']) }}</textarea></div>
            <div class="field-group"><label for="rr-keputusan">Keputusan lanjutan</label><input id="rr-keputusan" name="keputusan" value="{{ old('keputusan', $settings['keputusan']) }}" maxlength="500"></div>
        </section>

        <section class="project-form-main review-report-panel">
            <div class="form-section-heading"><span class="form-step">3</span><div><h2>Pengesahan</h2><p>Tabel tanda tangan, tiga kolom per baris. Baris dengan peran kosong diabaikan. Berlaku untuk semua sprint.</p></div></div>
            <div class="review-report-signers">
                <span>Peran / jabatan</span><span>Nama &amp; gelar</span><span>NIP / NIM</span>
                @foreach ($signers as $i => $signer)
                    <input aria-label="Peran penandatangan {{ $i + 1 }}" name="penandatangan[{{ $i }}][peran]" value="{{ old("penandatangan.$i.peran", $signer['peran'] ?? '') }}" maxlength="150" placeholder="mis. Pengguna Sistem, Staff Perencanaan">
                    <input aria-label="Nama penandatangan {{ $i + 1 }}" name="penandatangan[{{ $i }}][nama]" value="{{ old("penandatangan.$i.nama", $signer['nama'] ?? '') }}" maxlength="150" placeholder="Nama lengkap">
                    <input aria-label="Nomor identitas penandatangan {{ $i + 1 }}" name="penandatangan[{{ $i }}][nomor]" value="{{ old("penandatangan.$i.nomor", $signer['nomor'] ?? '') }}" maxlength="60" placeholder="NIP. 1985…">
                @endforeach
            </div>
            <p class="field-help">Tanda koma memisahkan baris pada judul kotak, mis. "Mengetahui / Menyetujui, Product Owner" menjadi dua baris.</p>
        </section>

        <div class="form-actions review-report-actions">
            <a class="button button-ghost" href="{{ route('projects.show', $project) }}#sprint-{{ $sprint->id }}">Batal</a>
            <button class="button button-primary" type="submit">Simpan &amp; unduh Word (.docx)</button>
        </div>
    </form>
@endsection
