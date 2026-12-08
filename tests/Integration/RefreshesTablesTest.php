<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Semitexa\Orm\Adapter\MySqlType;
use Semitexa\Orm\Attribute\Column;
use Semitexa\Orm\Attribute\FromTable;
use Semitexa\Orm\Attribute\PrimaryKey;
use Semitexa\Orm\Application\Service\Transaction\SharedTestTransaction;
use Semitexa\Orm\Domain\Model\ConnectionConfig;
use Semitexa\Orm\OrmManager;
use Semitexa\Testing\Traits\RefreshesTables;
use Semitexa\Testing\Traits\RollsBackDatabase;

/**
 * RefreshesTables against the MySQL test database: committed rows are emptied
 * by table name and by resource class, AUTO_INCREMENT starts again, and inside
 * a rolled-back test the tables are emptied without committing it.
 */
final class RefreshesTablesTest extends TestCase
{
    use RefreshesTables;

    public const TABLE = 'semitexa_testing_refresh_probe';
    private const CHILD = 'semitexa_testing_refresh_child';

    /** @var array<string, string|false> what APP_ENV and DB_TEST_DATABASE were before this class */
    private static array $environment = [];

    public static function setUpBeforeClass(): void
    {
        $orm = new OrmManager();
        // No skip: a gate that cannot reach the database must not pass.
        self::assertSame('mysql', $orm->getDriver(), 'These tests prove the MySQL path; bin/semitexa test:run runs them against the MySQL test database.');

        $adapter = $orm->getAdapter();
        $adapter->execute('DROP TABLE IF EXISTS ' . self::CHILD);
        $adapter->execute('DROP TABLE IF EXISTS ' . self::TABLE);
        $adapter->execute('CREATE TABLE ' . self::TABLE . ' (id INT AUTO_INCREMENT PRIMARY KEY, v VARCHAR(32) NOT NULL) ENGINE=InnoDB');
        // A referencing table: TRUNCATE of the parent is refused while
        // foreign key checks are on, even when the child is empty.
        $adapter->execute(
            'CREATE TABLE ' . self::CHILD . ' (id INT AUTO_INCREMENT PRIMARY KEY, probe_id INT NOT NULL,'
            . ' FOREIGN KEY (probe_id) REFERENCES ' . self::TABLE . ' (id)) ENGINE=InnoDB',
        );
        // A test run on the database these tables are in, for this class only.
        // The stack smoke runs every package's suite with the app's own .env
        // (APP_ENV=dev), not through test:run, and the trait refused there, as
        // it should for any table but these probes, which this class makes and
        // drops itself (installer#153's smoke, 2026-12-08).
        $database = $adapter->execute('SELECT DATABASE() AS d')->rows[0]['d'] ?? null;
        self::assertIsString($database);
        self::$environment = ['APP_ENV' => getenv('APP_ENV'), 'DB_TEST_DATABASE' => getenv('DB_TEST_DATABASE')];
        putenv('APP_ENV=test');
        putenv('DB_TEST_DATABASE=' . $database);
        $orm->shutdown();
    }

    public static function tearDownAfterClass(): void
    {
        try {
            $adapter = (new OrmManager())->getAdapter();
            $adapter->execute('DROP TABLE IF EXISTS ' . self::CHILD);
            $adapter->execute('DROP TABLE IF EXISTS ' . self::TABLE);
        } finally {
            // Put back even when the drops fail: the rest of the process runs
            // with what it had, not with this class's test run.
            foreach (self::$environment as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
            self::$environment = [];
        }
    }

    protected function setUp(): void
    {
        $adapter = (new OrmManager())->getAdapter();
        $adapter->execute('INSERT INTO ' . self::TABLE . " (v) VALUES ('a'), ('b')");
        $adapter->execute('INSERT INTO ' . self::CHILD . ' (probe_id) SELECT MIN(id) FROM ' . self::TABLE);
    }

    protected function tearDown(): void
    {
        // A failed assertion above must not leave the transaction open.
        try {
            SharedTestTransaction::for('default', 'mysql')?->rollBack();
        } catch (\LogicException $e) {
            // Dropped: only "committed before the test ended", the DDL and
            // TRUNCATE cases these tests provoke and assert themselves.
            if (!str_contains($e->getMessage(), 'was committed before the test ended')) {
                throw $e;
            }
        }
        $this->refreshTables(self::CHILD, self::TABLE);
    }

    #[Test]
    public function a_database_other_than_the_test_database_is_left_as_it_is(): void
    {
        // The server is on the test database; say the test database is another
        // one, and the server's answer no longer matches: as when phpunit runs
        // in the app container on the database the developer works in.
        $previous = getenv('DB_TEST_DATABASE');
        putenv('DB_TEST_DATABASE=semitexa_testing_not_this_one');
        try {
            $this->refreshTables(self::CHILD, self::TABLE);
            self::fail('A database other than DB_TEST_DATABASE was emptied.');
        } catch (\LogicException $e) {
            self::assertStringContainsString("not the test database 'semitexa_testing_not_this_one'", $e->getMessage());
        } finally {
            putenv($previous === false ? 'DB_TEST_DATABASE' : 'DB_TEST_DATABASE=' . $previous);
        }

        self::assertSame(2, self::rows(self::TABLE));
        self::assertSame(1, self::rows(self::CHILD));
    }

    #[Test]
    public function tables_named_or_given_by_resource_are_emptied_and_counters_reset(): void
    {
        $this->refreshTables(self::CHILD, RefreshProbeResource::class);

        self::assertSame(0, self::rows(self::TABLE));
        self::assertSame(0, self::rows(self::CHILD));

        $adapter = (new OrmManager())->getAdapter();
        $adapter->execute('INSERT INTO ' . self::TABLE . " (v) VALUES ('c')");
        self::assertSame(1, (int) $adapter->execute('SELECT MAX(id) AS m FROM ' . self::TABLE)->rows[0]['m'], 'AUTO_INCREMENT starts again');
    }

    #[Test]
    public function inside_a_rolled_back_test_tables_are_emptied_without_committing_it(): void
    {
        $test = new class () {
            use RollsBackDatabase;
            use RefreshesTables;

            public function begin(): void
            {
                $this->beginDatabaseTransaction();
            }

            public function refresh(string ...$tables): void
            {
                $this->refreshTables(...$tables);
            }

            public function end(): void
            {
                $this->rollBackDatabaseTransaction();
            }
        };

        $test->begin();
        $test->refresh(self::CHILD, self::TABLE);
        self::assertSame(
            0,
            (int) (new OrmManager())->getAdapter()->execute('SELECT COUNT(*) AS c FROM ' . self::TABLE)->rows[0]['c'],
            'emptied for the test',
        );
        self::assertSame(2, self::rows(self::TABLE), 'but not committed');
        // Would fail with "was committed" had the refresh truncated.
        $test->end();

        self::assertSame(2, self::rows(self::TABLE), 'and back after it, since the emptying was rolled back too');
        self::assertSame(1, self::rows(self::CHILD));
    }

    private static function rows(string $table): int
    {
        $observer = new OrmManager(config: ConnectionConfig::fromEnvironment('default'), connectionName: 'refresh_observer');

        return (int) $observer->getAdapter()->execute('SELECT COUNT(*) AS c FROM ' . $table)->rows[0]['c'];
    }
}

#[FromTable(name: RefreshesTablesTest::TABLE)]
final readonly class RefreshProbeResource
{
    public function __construct(
        #[PrimaryKey(strategy: 'auto')]
        #[Column(type: MySqlType::Int)]
        public int $id,
        #[Column(type: MySqlType::Varchar, length: 32)]
        public string $v,
    ) {
    }
}
