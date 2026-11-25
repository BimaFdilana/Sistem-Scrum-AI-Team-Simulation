<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class ProjectDownloadTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/download-'.uniqid());
        File::ensureDirectoryExists($this->root.'/app');
    }

    protected function tearDown(): void
    {
        @chmod($this->root.'/storage/framework/testing/disks/local/usulan', 0755);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_download_contains_project_files_and_skips_unreadable_test_leftovers(): void
    {
        file_put_contents($this->root.'/.gitignore', "/vendor\n.env\n/storage/framework/testing\n");
        file_put_contents($this->root.'/app/Tracked.php', '<?php // dilacak');
        $this->git('init', '-q');
        $this->git('add', '.');
        $this->git('-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '-m', 'awal');

        file_put_contents($this->root.'/app/Baru.php', '<?php // belum di-commit');
        file_put_contents($this->root.'/.env', 'APP_KEY=rahasia');
        File::ensureDirectoryExists($this->root.'/vendor/pkg');
        file_put_contents($this->root.'/vendor/pkg/x.php', '<?php');
        // Sisa tes agen yang dibuat pengguna OS lain: tidak bisa dibaca oleh web.
        $leftover = $this->root.'/storage/framework/testing/disks/local/usulan';
        File::ensureDirectoryExists($leftover);
        file_put_contents($leftover.'/dok.pdf', '%PDF');
        chmod($leftover, 0000);

        $project = Project::query()->create([
            'name' => 'SIPUA', 'project_type' => 'NEW_PROJECT', 'stack' => 'Laravel',
            'status' => 'BASELINE_READY', 'workspace_path' => $this->root,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('projects.download', $project));

        $response->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($names);

        $this->assertSame(['.gitignore', 'app/Baru.php', 'app/Tracked.php'], $names);
    }

    private function git(string ...$args): void
    {
        $process = new Process(['git', ...$args], $this->root);
        $process->mustRun();
    }
}
