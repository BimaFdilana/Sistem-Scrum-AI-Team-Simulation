<?php

namespace App\Support\Reports;

use PhpOffice\PhpWord\Element\Cell;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Menulis Laporan Sprint Review ke file Word (.docx) mengikuti template
 * "Dokumentasi Sprint Review": kotak judul biru, tabel identitas, rekap
 * verifikasi, temuan, status item, slot screenshot, dan tabel pengesahan.
 */
class SprintReviewDocx
{
    private const NAVY = '253A84';

    private const LABEL_BG = 'F0F3F8';

    private const LINE = 'C9D1DE';

    private const MUTED = '9AA3B2';

    private const FONT = 'Calibri';

    private const BULLET = 'sprint-review-bullet';

    /** @param  array<string, mixed>  $report  hasil SprintReviewReport::build() */
    public function write(array $report, string $path): void
    {
        // Tanpa ini "&" dan "<" di judul story merusak document.xml.
        Settings::setOutputEscapingEnabled(true);
        $word = new PhpWord;
        $word->setDefaultFontName(self::FONT);
        $word->setDefaultFontSize(11);
        $word->setDefaultParagraphStyle(['spaceAfter' => $this->pt(4), 'lineHeight' => 1.25]);
        $word->addNumberingStyle(self::BULLET, ['type' => 'multilevel', 'levels' => [
            ['format' => 'bullet', 'text' => '•', 'left' => 360, 'hanging' => 360, 'tabPos' => 360],
        ]]);

        $section = $word->addSection([
            'pageSizeW' => 11906, 'pageSizeH' => 16838, // A4 dalam twip bulat
            'marginTop' => $this->cm(2.5), 'marginBottom' => $this->cm(2.2),
            'marginLeft' => $this->cm(2.5), 'marginRight' => $this->cm(2.2),
        ]);
        $section->addHeader()->addText($report['header_lengkap'], ['size' => 8, 'color' => self::MUTED], ['alignment' => Jc::END]);
        if (trim((string) $report['footer']) !== '') {
            $section->addFooter()->addText($report['footer'], ['size' => 8, 'color' => self::MUTED], ['alignment' => Jc::CENTER]);
        }

        $this->titleBox($section, $report);
        $this->identity($section, $report);

        $this->heading($section, '1. Ringkasan Hasil Demonstrasi');
        $section->addText($report['ringkasan'], null, ['alignment' => Jc::BOTH, 'spaceAfter' => $this->pt(10)]);

        $this->heading($section, '2. Rekap Verifikasi Demonstrasi & Acceptance Criteria');
        $this->verification($section, $report['items']);

        $this->heading($section, '3. Catatan Masukan, Temuan, dan Tindak Lanjut Backlog');
        $this->findings($section, $report['temuan']);

        $this->heading($section, '4. Ringkasan Status Item Sprint');
        $this->statusLine($section, 'Selesai (Done): ', $report['selesai'] === [] ? 'Belum ada item yang selesai.' : implode(', ', $report['selesai']).'.');
        $this->statusLine($section, 'Lanjutan / Perbaikan (Follow-up / Backlog): ', $report['lanjutan'] === [] ? 'Tidak ada — seluruh item sprint selesai.' : implode(', ', $report['lanjutan']).'.');

        $this->heading($section, '5. Bukti Dokumentasi Tampilan (Screenshot)');
        $this->screenshots($section, $report['gambar']);

        $this->heading($section, '6. Catatan Penutup & Pengesahan Review');
        $this->labelled($section, 'Catatan Product Owner: ', trim((string) $report['catatan_po']) !== '' ? $report['catatan_po'] : '[Tuliskan catatan Product Owner atas hasil sprint review]');
        $this->labelled($section, 'Keputusan Lanjutan: ', $report['keputusan']);
        $section->addTextBreak(1);
        $this->signatures($section, $report['penandatangan']);

        // PhpWord 1.1 memakai null sebagai kunci array (deprecated di PHP 8.5); tidak berpengaruh pada hasil.
        set_error_handler(fn (int $level) => $level === E_DEPRECATED || $level === E_USER_DEPRECATED, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);
        } finally {
            restore_error_handler();
        }
    }

    private function titleBox(Section $section, array $report): void
    {
        $table = $section->addTable(['borderSize' => 0, 'borderColor' => self::NAVY, 'cellMargin' => $this->pt(9), 'width' => 100 * 50, 'unit' => 'pct']);
        $cell = $table->addRow()->addCell(null, ['bgColor' => self::NAVY]);
        $cell->addText($report['judul'], ['bold' => true, 'size' => 15, 'color' => 'FFFFFF'], ['spaceAfter' => $this->pt(2)]);
        $cell->addText($report['subjudul'], ['size' => 11, 'color' => 'FFFFFF'], ['spaceAfter' => 0]);
        $section->addTextBreak(1, ['size' => 6]);
    }

    private function identity(Section $section, array $report): void
    {
        $table = $section->addTable($this->tableStyle());
        foreach ([
            'Nama Aplikasi' => $report['nama_aplikasi'],
            'Sprint' => $report['sprint_label'],
            'Tanggal Pelaksanaan' => $report['tanggal_label'],
            'Sprint Goal' => $report['sprint_goal'],
            'Peran Terlibat' => $report['peran_terlibat'],
        ] as $label => $value) {
            $row = $table->addRow(null, ['cantSplit' => true]);
            $row->addCell($this->cm(4.8), ['bgColor' => self::LABEL_BG])->addText($label, ['bold' => true], ['spaceAfter' => 0]);
            $row->addCell($this->cm(11.5))->addText((string) $value, null, ['spaceAfter' => 0]);
        }
        $section->addTextBreak(1, ['size' => 6]);
    }

    private function heading(Section $section, string $text): void
    {
        $table = $section->addTable(['borderBottomSize' => 12, 'borderBottomColor' => self::NAVY, 'cellMarginLeft' => 0, 'width' => 100 * 50, 'unit' => 'pct']);
        $table->addRow()->addCell()->addText($text, ['bold' => true, 'size' => 13, 'color' => self::NAVY], ['spaceBefore' => $this->pt(10), 'spaceAfter' => $this->pt(3), 'keepNext' => true]);
        $section->addTextBreak(1, ['size' => 4]);
    }

    /** @param  array<int, array<string, mixed>>  $items */
    private function verification(Section $section, array $items): void
    {
        $table = $section->addTable($this->tableStyle());
        $widths = [1.2, 1.9, 4.4, 2.6, 6.2];
        $header = $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach (['No.', 'ID Story', 'Nama Fitur / Komponen', 'Status Demo', 'Ringkasan Hasil Verifikasi Acceptance Criteria'] as $i => $title) {
            $header->addCell($this->cm($widths[$i]), ['bgColor' => self::NAVY, 'valign' => 'center'])
                ->addText($title, ['bold' => true, 'color' => 'FFFFFF', 'size' => 10], ['alignment' => $i < 2 ? Jc::CENTER : Jc::START, 'spaceAfter' => 0]);
        }

        if ($items === []) {
            $table->addRow()->addCell($this->cm(16.3), ['gridSpan' => 5])->addText('Belum ada user story pada sprint ini.', ['italic' => true, 'color' => '6B7280'], ['spaceAfter' => 0]);
        }

        foreach ($items as $item) {
            $row = $table->addRow(null, ['cantSplit' => true]);
            $row->addCell($this->cm($widths[0]))->addText((string) $item['no'], null, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $row->addCell($this->cm($widths[1]))->addText($item['id'], ['bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            $row->addCell($this->cm($widths[2]))->addText($item['fitur'], null, ['spaceAfter' => 0]);
            $this->demoStatus($row->addCell($this->cm($widths[3])), $item['status']);
            $row->addCell($this->cm($widths[4]))->addText($item['verifikasi'], ['size' => 10], ['spaceAfter' => 0]);
        }
        $section->addTextBreak(1, ['size' => 6]);
    }

    /** "[Lulus / Revisi]" dengan pilihan yang tidak berlaku dicoret, seperti template. */
    private function demoStatus(Cell $cell, string $status): void
    {
        if ($status === 'BELUM') {
            $cell->addText('Belum diuji', ['italic' => true, 'color' => '6B7280'], ['spaceAfter' => 0]);

            return;
        }
        $run = $cell->addTextRun(['spaceAfter' => 0]);
        $run->addText('[');
        $run->addText('Lulus', $status === 'LULUS' ? ['bold' => true] : ['strikethrough' => true, 'color' => '6B7280']);
        $run->addText(' / ');
        $run->addText('Revisi', $status === 'REVISI' ? ['bold' => true] : ['strikethrough' => true, 'color' => '6B7280']);
        $run->addText(']');
    }

    /** @param  array<int, array<string, string>>  $findings */
    private function findings(Section $section, array $findings): void
    {
        if ($findings === []) {
            $section->addListItem('[Tuliskan temuan / masukan dari sesi review, bila ada]', 0, ['italic' => true, 'color' => '6B7280'], self::BULLET);
            $section->addTextBreak(1, ['size' => 6]);

            return;
        }

        foreach ($findings as $index => $finding) {
            $item = $section->addListItemRun(0, self::BULLET, ['spaceBefore' => $this->pt(4), 'keepNext' => true]);
            $item->addText('Temuan / Masukan '.($index + 1).': '.$finding['judul'], ['bold' => true]);
            $indent = ['indentation' => ['left' => $this->cm(1.0)], 'alignment' => Jc::BOTH];
            if (trim((string) ($finding['uraian'] ?? '')) !== '') {
                $this->labelled($section, 'Uraian Kondisi: ', $finding['uraian'], $indent);
            }
            if (trim((string) ($finding['tindak_lanjut'] ?? '')) !== '') {
                $this->labelled($section, 'Tindak Lanjut Scrum: ', $finding['tindak_lanjut'], $indent);
            }
        }
        $section->addTextBreak(1, ['size' => 6]);
    }

    private function statusLine(Section $section, string $label, string $text): void
    {
        $run = $section->addListItemRun(0, self::BULLET, ['alignment' => Jc::BOTH, 'spaceAfter' => $this->pt(6)]);
        $run->addText($label, ['bold' => true]);
        $run->addText($text);
    }

    private function labelled(Section $section, string $label, string $text, array $paragraph = []): void
    {
        $run = $section->addTextRun(['alignment' => Jc::BOTH, 'spaceAfter' => $this->pt(5), ...$paragraph]);
        $run->addText($label, ['bold' => true]);
        $run->addText($text);
    }

    /** @param  array<int, string>  $captions */
    private function screenshots(Section $section, array $captions): void
    {
        $captions = $captions === [] ? ['Gambar 1 — Tampilan aplikasi'] : $captions;
        $table = $section->addTable($this->tableStyle());
        foreach (array_chunk($captions, 2) as $pair) {
            $title = $table->addRow(null, ['cantSplit' => true]);
            $body = $table->addRow($this->cm(5.5), ['cantSplit' => true]);
            foreach ([0, 1] as $i) {
                $caption = $pair[$i] ?? null;
                $title->addCell($this->cm(8.15), ['bgColor' => self::LABEL_BG])
                    ->addText($caption ?? '', ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                $body->addCell($this->cm(8.15), ['valign' => 'center'])
                    ->addText($caption ? '[Tempelkan tangkapan layar di sini]' : '', ['italic' => true, 'size' => 9, 'color' => '6B7280'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
            }
        }
        $section->addTextBreak(1, ['size' => 6]);
    }

    /** @param  array<int, array<string, string>>  $signers */
    private function signatures(Section $section, array $signers): void
    {
        if ($signers === []) {
            $signers = [['peran' => 'Mengetahui / Menyetujui, Product Owner', 'nama' => '', 'nomor' => ''], ['peran' => 'Disusun oleh, Scrum Master / Peneliti', 'nama' => '', 'nomor' => '']];
        }

        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '000000', 'cellMargin' => $this->pt(5), 'alignment' => Jc::CENTER]);
        foreach (array_chunk($signers, 3) as $group) {
            $row = $table->addRow($this->cm(4.2), ['cantSplit' => true]);
            foreach ([0, 1, 2] as $i) {
                $cell = $row->addCell($this->cm(5.4));
                $signer = $group[$i] ?? null;
                if (! $signer) {
                    continue;
                }
                foreach (preg_split('/\s*,\s*|\R/', (string) $signer['peran'], 2) as $j => $line) {
                    $cell->addText($j === 0 && str_contains((string) $signer['peran'], ',') ? $line.',' : $line, null, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                }
                $cell->addTextBreak(3);
                $cell->addText(trim((string) $signer['nama']) !== '' ? $signer['nama'] : '(............................................)', ['bold' => true, 'underline' => trim((string) $signer['nama']) !== '' ? 'single' : 'none'], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                if (trim((string) ($signer['nomor'] ?? '')) !== '') {
                    $cell->addText($signer['nomor'], ['bold' => true], ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                }
            }
        }
    }

    private function cm(float $centimeters): int
    {
        return (int) round(Converter::cmToTwip($centimeters));
    }

    private function pt(float $points): int
    {
        return (int) round(Converter::pointToTwip($points));
    }

    private function tableStyle(): array
    {
        return [
            'borderSize' => 6, 'borderColor' => self::LINE,
            'cellMargin' => $this->pt(5),
            'width' => 100 * 50, 'unit' => 'pct',
        ];
    }
}
