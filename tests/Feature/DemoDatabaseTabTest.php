<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Support\Demo\DemoDatabaseInspector;
use App\Support\Demo\DemoServerManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Tests\TestCase;

class DemoDatabaseTabTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = Project::query()->create(['name' => 'SIPUA', 'project_type' => 'NEW_PROJECT', 'stack' => 'Laravel', 'status' => 'BASELINE_READY']);
        $this->path = DemoServerManager::databasePath($this->project);
        File::ensureDirectoryExists(dirname($this->path));
        @unlink($this->path);
        $this->mock(DemoServerManager::class, fn ($mock) => $mock->shouldReceive('runningFor')->andReturn(null));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    private function seedDemoDatabase(): void
    {
        $pdo = new PDO('sqlite:'.$this->path);
        $pdo->beginTransaction(); // tanpa transaksi setiap INSERT menunggu sync disk
        $pdo->exec('CREATE TABLE units (id INTEGER PRIMARY KEY, nama VARCHAR NOT NULL)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name VARCHAR NOT NULL, nip VARCHAR, password VARCHAR NOT NULL, remember_token VARCHAR, unit_id INTEGER REFERENCES units(id))');
        $pdo->exec('CREATE TABLE usulans (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id), judul TEXT, status VARCHAR DEFAULT \'draft\')');
        $pdo->exec('CREATE TABLE sessions (id VARCHAR PRIMARY KEY, payload TEXT)');
        $pdo->exec("INSERT INTO units VALUES (1, 'Teknik Informatika')");
        $pdo->exec("INSERT INTO users VALUES (1, 'Admin Demo', '199001012020121001', '\$2y\$12\$hashrahasia', 'tokenrahasia', 1)");
        for ($i = 1; $i <= 60; $i++) {
            $pdo->exec("INSERT INTO usulans (user_id, judul) VALUES (1, 'Usulan {$i}')");
        }
        $pdo->exec("INSERT INTO sessions VALUES ('s1', 'payload-rahasia')");
        $pdo->commit();
    }

    public function test_inspector_reads_structure_relations_and_masks_secrets(): void
    {
        $this->seedDemoDatabase();
        $inspector = DemoDatabaseInspector::for($this->project);

        $tables = collect($inspector->tables())->keyBy('name');
        $this->assertSame(['sessions', 'units', 'users', 'usulans'], $tables->keys()->sort()->values()->all());
        $this->assertTrue($tables['sessions']['system']);
        $this->assertSame([['column' => 'unit_id', 'table' => 'units', 'to' => 'id']], $tables['users']['relations']);
        $this->assertSame(60, $tables['usulans']['rows']);
        $password = collect($tables['users']['columns'])->firstWhere('name', 'password');
        $this->assertTrue($password['secret']);
        $this->assertFalse($password['nullable']);

        $users = $inspector->rows('users');
        $row = array_combine($users['columns'], $users['rows'][0]);
        $this->assertSame('199001012020121001', $row['nip']);
        $this->assertSame('••••••', $row['password']);
        $this->assertSame('••••••', $row['remember_token']);

        $page2 = $inspector->rows('usulans', 2);
        $this->assertSame([2, 2], [$page2['page'], $page2['pages']]);
        $this->assertCount(10, $page2['rows']);

        $this->assertTrue($inspector->rows('sessions')['hidden']);
        $this->assertSame([], $inspector->rows('sessions')['rows']);
    }

    public function test_inspector_rejects_unknown_tables_and_never_writes(): void
    {
        $this->seedDemoDatabase();
        $before = md5_file($this->path);

        try {
            DemoDatabaseInspector::for($this->project)->rows('users; DROP TABLE users');
            $this->fail('nama tabel asing harus ditolak');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('tidak ditemukan', $exception->getMessage());
        }

        DemoDatabaseInspector::for($this->project)->tables();
        $this->assertSame($before, md5_file($this->path));
    }

    public function test_database_tab_shows_diagram_data_table_list_and_rows(): void
    {
        $this->seedDemoDatabase();
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get(route('projects.release.show', [$this->project, 'tab' => 'database', 'table' => 'users']));

        $page->assertOk()
            ->assertSee('3 tabel aplikasi · 2 relasi')
            ->assertSee('id="db-erd-data"', false)
            ->assertSee('Unduh PNG')
            ->assertSee('Struktur kolom')
            ->assertSee('Admin Demo')
            ->assertSee('199001012020121001')
            ->assertSee('••••••')
            ->assertDontSee('hashrahasia')
            ->assertDontSee('tokenrahasia')
            ->assertSee('Dirujuk oleh: usulans.user_id')
            ->assertSee('js/demo-erd.js', false);

        $data = json_decode((string) str($page->getContent())->betweenFirst('<script type="application/json" id="db-erd-data">', '</script>'), true);
        $this->assertSame(['units', 'users', 'usulans'], array_column($data, 'name'), 'tabel sistem tidak ikut diagram');
        $this->assertSame(['table' => 'units', 'column' => 'id'], collect($data[1]['columns'])->firstWhere('name', 'unit_id')['fk']);

        $this->actingAs($user)->get(route('projects.release.show', [$this->project, 'tab' => 'database', 'table' => 'sessions']))
            ->assertOk()->assertSee('isinya tidak ditampilkan')->assertDontSee('payload-rahasia');
    }

    public function test_tab_explains_when_the_demo_database_does_not_exist_yet(): void
    {
        $this->actingAs(User::factory()->create())->get(route('projects.release.show', [$this->project, 'tab' => 'database']))
            ->assertOk()
            ->assertSee('Database demo belum ada')
            ->assertSee('Jalankan demo');
    }

    public function test_release_page_has_the_database_tab_link(): void
    {
        $this->actingAs(User::factory()->create())->get(route('projects.release.show', $this->project))
            ->assertOk()
            ->assertSee('href="'.route('projects.release.show', [$this->project, 'tab' => 'database']).'"', false);
    }
}
