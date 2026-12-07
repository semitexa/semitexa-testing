<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Traits;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Semitexa\Orm\Adapter\MySqlType;
use Semitexa\Orm\Attribute\Column;
use Semitexa\Orm\Attribute\Connection;
use Semitexa\Orm\Attribute\FromTable;
use Semitexa\Orm\Attribute\PrimaryKey;
use Semitexa\Testing\Traits\RefreshesTables;

/**
 * RefreshesTables refuses before a row is touched when the connection is not a
 * test database, and still empties one that is: proven on SQLite files, so it
 * needs no server. The MySQL side is RefreshesTablesTest's.
 */
final class RefreshesTablesRefusalTest extends TestCase
{
    private const ENV = ['APP_ENV', 'DB_REFRESH_GUARD_DRIVER', 'DB_REFRESH_GUARD_SQLITE_PATH', 'DB_REFRESH_GUARD_SQLITE_MEMORY'];

    /** @var array<string, string|false> */
    private array $previous = [];

    /** @var list<string> */
    private array $cleanup = [];

    protected function setUp(): void
    {
        foreach (self::ENV as $key) {
            $this->previous[$key] = getenv($key);
        }
        putenv('DB_REFRESH_GUARD_DRIVER=sqlite');
        // Memory mode wins over the path: an inherited one would test an empty database.
        putenv('DB_REFRESH_GUARD_SQLITE_MEMORY=0');
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
        foreach ($this->cleanup as $path) {
            is_dir($path) ? rmdir($path) : @unlink($path);
        }
    }

    #[Test]
    public function a_sqlite_file_outside_the_temp_directory_is_left_as_it_is(): void
    {
        // Under the package, not the temp directory: where a project's own file lives.
        $dir = __DIR__ . '/refresh-guard-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $file = $dir . '/app.sqlite';
        $this->cleanup = [$file, $dir];
        self::seed($file);
        putenv('APP_ENV=test');
        putenv('DB_REFRESH_GUARD_SQLITE_PATH=' . $file);

        try {
            self::refresher()->refresh();
            self::fail('A SQLite file outside the temp directory was emptied.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('outside', $e->getMessage());
        }
        self::assertSame(2, self::rows($file));
    }

    #[Test]
    public function outside_a_test_run_even_a_temp_file_is_left_as_it_is(): void
    {
        $file = $this->tempFile();
        self::seed($file);
        putenv('APP_ENV=dev');
        putenv('DB_REFRESH_GUARD_SQLITE_PATH=' . $file);

        try {
            self::refresher()->refresh();
            self::fail('Tables were emptied under APP_ENV=dev.');
        } catch (\LogicException $e) {
            self::assertStringContainsString("APP_ENV is 'dev'", $e->getMessage());
        }
        self::assertSame(2, self::rows($file));
    }

    #[Test]
    public function a_temp_file_in_a_test_run_is_emptied(): void
    {
        $file = $this->tempFile();
        self::seed($file);
        putenv('APP_ENV=test');
        putenv('DB_REFRESH_GUARD_SQLITE_PATH=' . $file);

        self::refresher()->refresh();

        self::assertSame(0, self::rows($file));
    }

    private function tempFile(): string
    {
        $file = sys_get_temp_dir() . '/refresh-guard-' . bin2hex(random_bytes(4)) . '.sqlite';
        $this->cleanup = [$file];

        return $file;
    }

    private static function seed(string $file): void
    {
        $pdo = new \PDO('sqlite:' . $file);
        $pdo->exec('CREATE TABLE ' . RefreshGuardProbeResource::TABLE . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, v TEXT NOT NULL)');
        $pdo->exec('INSERT INTO ' . RefreshGuardProbeResource::TABLE . " (v) VALUES ('a'), ('b')");
    }

    private static function rows(string $file): int
    {
        return (int) (new \PDO('sqlite:' . $file))->query('SELECT COUNT(*) FROM ' . RefreshGuardProbeResource::TABLE)->fetchColumn();
    }

    private static function refresher(): object
    {
        return new class {
            use RefreshesTables;

            public function refresh(): void
            {
                $this->refreshTables(RefreshGuardProbeResource::class);
            }
        };
    }
}

#[FromTable(name: RefreshGuardProbeResource::TABLE)]
#[Connection(name: 'refresh-guard')]
final readonly class RefreshGuardProbeResource
{
    public const TABLE = 'semitexa_testing_refresh_guard_probe';

    public function __construct(
        #[PrimaryKey(strategy: 'auto')]
        #[Column(type: MySqlType::Int)]
        public int $id,
        #[Column(type: MySqlType::Varchar, length: 32)]
        public string $v,
    ) {
    }
}
