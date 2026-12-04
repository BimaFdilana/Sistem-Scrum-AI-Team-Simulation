<?php

namespace App\Support\Demo;

use App\Models\Project;
use Illuminate\Support\Str;
use PDO;
use Pdo\Sqlite;
use RuntimeException;

/**
 * Membaca database demo project secara hanya-baca untuk tab "Database" di Demo & Rilis:
 * struktur tabel, relasi (foreign key) untuk diagram, dan contoh isi data.
 *
 * Koneksi dibuka read-only, nama tabel selalu dicocokkan dengan daftar tabel yang ada,
 * dan kolom rahasia (password, token, dsb.) tidak pernah dikirim ke browser.
 */
class DemoDatabaseInspector
{
    public const PER_PAGE = 50;

    /** Tabel bawaan Laravel: tetap terdaftar, tetapi tidak ikut diagram dan isinya tidak ditampilkan. */
    public const SYSTEM_TABLES = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'password_resets', 'personal_access_tokens', 'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring', 'scrumspace_migration_hashes'];

    /** Kolom yang nilainya selalu disamarkan. */
    private const SECRET_PATTERN = '/(password|passwd|remember_token|token|secret|api_?key|two_factor|otp|private_key)/i';

    private ?PDO $pdo = null;

    public function __construct(private string $path) {}

    public static function for(Project $project): self
    {
        return new self(DemoServerManager::databasePath($project));
    }

    public function exists(): bool
    {
        return is_file($this->path) && filesize($this->path) > 0;
    }

    public function sizeBytes(): int
    {
        return $this->exists() ? (int) filesize($this->path) : 0;
    }

    /**
     * @return array<int, array{name: string, system: bool, rows: int, columns: array<int, array{name: string, type: string, nullable: bool, default: ?string, pk: bool, fk: ?array{table: string, column: string}, secret: bool}>, relations: array<int, array{column: string, table: string, to: string}>}>
     */
    public function tables(): array
    {
        $names = $this->tableNames();

        return array_map(function (string $name) {
            $relations = array_map(fn (array $fk) => [
                'column' => (string) $fk['from'],
                'table' => (string) $fk['table'],
                'to' => (string) ($fk['to'] ?? 'id') ?: 'id',
            ], $this->query('PRAGMA foreign_key_list('.$this->quote($name).')'));
            $byColumn = collect($relations)->keyBy('column');

            return [
                'name' => $name,
                'system' => in_array($name, self::SYSTEM_TABLES, true),
                'rows' => (int) $this->query('SELECT COUNT(*) AS c FROM '.$this->quote($name))[0]['c'],
                'columns' => array_map(fn (array $column) => [
                    'name' => (string) $column['name'],
                    'type' => Str::upper((string) $column['type']) ?: '—',
                    'nullable' => ! (int) $column['notnull'] && ! (int) $column['pk'],
                    'default' => $column['dflt_value'] !== null ? (string) $column['dflt_value'] : null,
                    'pk' => (int) $column['pk'] > 0,
                    'fk' => ($fk = $byColumn->get($column['name'])) ? ['table' => $fk['table'], 'column' => $fk['to']] : null,
                    'secret' => $this->isSecret((string) $column['name']),
                ], $this->query('PRAGMA table_info('.$this->quote($name).')')),
                'relations' => $relations,
            ];
        }, $names);
    }

    /**
     * Contoh isi tabel, nilai rahasia disamarkan dan teks panjang dipotong.
     *
     * @return array{columns: array<int, string>, rows: array<int, array<int, ?string>>, total: int, page: int, pages: int, hidden: bool}
     */
    public function rows(string $table, int $page = 1): array
    {
        if (! in_array($table, $this->tableNames(), true)) {
            throw new RuntimeException('Tabel tidak ditemukan di database demo.');
        }

        $columns = array_column($this->query('PRAGMA table_info('.$this->quote($table).')'), 'name');
        $total = (int) $this->query('SELECT COUNT(*) AS c FROM '.$this->quote($table))[0]['c'];
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);

        if (in_array($table, self::SYSTEM_TABLES, true)) {
            return ['columns' => $columns, 'rows' => [], 'total' => $total, 'page' => 1, 'pages' => 1, 'hidden' => true];
        }

        $order = in_array('id', $columns, true) ? ' ORDER BY "id"' : '';
        $rows = $this->query('SELECT * FROM '.$this->quote($table).$order.' LIMIT '.self::PER_PAGE.' OFFSET '.(($page - 1) * self::PER_PAGE));

        return [
            'columns' => $columns,
            'rows' => array_map(fn (array $row) => array_map(
                fn (string $column) => $this->display($column, $row[$column] ?? null),
                $columns,
            ), $rows),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'hidden' => false,
        ];
    }

    public function isSecret(string $column): bool
    {
        return (bool) preg_match(self::SECRET_PATTERN, $column);
    }

    private function display(string $column, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($this->isSecret($column)) {
            return '••••••';
        }
        if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
            return '[data biner '.strlen($value).' byte]';
        }

        return Str::limit((string) $value, 160);
    }

    /** @return array<int, string> */
    private function tableNames(): array
    {
        return array_column($this->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"), 'name');
    }

    /** @return array<int, array<string, mixed>> */
    private function query(string $sql): array
    {
        return $this->connection()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function connection(): PDO
    {
        if (! $this->exists()) {
            throw new RuntimeException('Database demo belum ada. Jalankan demo sekali untuk membuatnya.');
        }

        return $this->pdo ??= tap(new PDO('sqlite:'.$this->path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ...(class_exists(Sqlite::class)
                ? [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]
                : [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]),
        ]), fn (PDO $pdo) => $pdo->exec('PRAGMA busy_timeout = 3000'));
    }

    private function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
