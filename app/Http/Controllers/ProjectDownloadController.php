<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\Projects\ProjectEnvironment;
use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Process\Process;
use ZipArchive;

class ProjectDownloadController extends Controller
{
    /** Bila workspace bukan repo git: folder yang tidak pernah ikut. */
    private const EXCLUDED = ['vendor', 'node_modules', '.git', '.env', 'storage', 'bootstrap/cache'];

    /**
     * Unduh workspace project sebagai ZIP.
     *
     * Isinya mengikuti git: file yang dilacak ditambah file baru yang tidak di-ignore.
     * Dengan begitu vendor, .env, database, cache, dan sisa tes (yang bisa saja dibuat
     * pengguna OS lain dan tidak terbaca oleh web) tidak pernah disentuh.
     */
    public function download(Project $project): BinaryFileResponse
    {
        $root = rtrim((string) $project->workspace_path, '/');
        if ($root === '' || ! is_dir($root)) {
            abort(422, 'Baseline project belum siap.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'scrumspace-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP.');
        }

        foreach ($this->projectFiles($root) as $relative) {
            $path = $root.'/'.$relative;
            if (is_file($path) && is_readable($path)) {
                $zip->addFile($path, $relative);
            }
        }
        $zip->close();

        return response()->download($zipPath, Str::slug($project->name).'-'.now()->format('Ymd-His').'.zip')
            ->deleteFileAfterSend(true);
    }

    /** @return array<int, string> path relatif terhadap root */
    private function projectFiles(string $root): array
    {
        if (is_dir($root.'/.git') || is_file($root.'/.git')) {
            $git = new Process(['git', 'ls-files', '--cached', '--others', '--exclude-standard', '-z'], $root, ProjectEnvironment::scrubbed(), null, 60);
            $git->run();
            if ($git->isSuccessful()) {
                return array_values(array_unique(array_filter(explode("\0", $git->getOutput()), fn (string $path) => $path !== '')));
            }
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD // folder yang tidak terbaca dilewati, bukan error 500
        );
        foreach ($iterator as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            foreach (self::EXCLUDED as $excluded) {
                if ($relative === $excluded || str_starts_with($relative, $excluded.'/')) {
                    continue 2;
                }
            }
            $files[] = $relative;
        }

        return $files;
    }
}
