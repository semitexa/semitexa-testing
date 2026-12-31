<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Database;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Semitexa\Testing\Application\Service\Database\TestDatabaseGuard;

final class TestDatabaseGuardTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $dir = sys_get_temp_dir() . '/test-database-guard-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $this->dir = (string) realpath($dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    #[Test]
    public function the_test_database_under_app_env_test_passes(): void
    {
        self::assertNull(TestDatabaseGuard::refusal('default', 'mysql', 'semitexa_test', ['APP_ENV' => 'test', 'DB_TEST_DATABASE' => null]));
        self::assertNull(TestDatabaseGuard::refusal('default', 'mysql', 'shop_test', ['APP_ENV' => 'test', 'DB_TEST_DATABASE' => 'shop_test']));
    }

    #[Test]
    public function the_database_the_developer_works_in_is_refused(): void
    {
        $refusal = TestDatabaseGuard::refusal('default', 'mysql', 'semitexa', ['APP_ENV' => 'test', 'DB_TEST_DATABASE' => 'semitexa_test']);

        self::assertNotNull($refusal);
        self::assertStringContainsString("on 'semitexa', not the test database 'semitexa_test'", $refusal);
        self::assertStringContainsString('bin/semitexa test:run', $refusal);
    }

    #[Test]
    public function the_test_database_outside_a_test_run_is_refused(): void
    {
        foreach (['dev', 'prod', '', null] as $appEnv) {
            $refusal = TestDatabaseGuard::refusal('default', 'mysql', 'semitexa_test', ['APP_ENV' => $appEnv, 'DB_TEST_DATABASE' => 'semitexa_test']);
            self::assertNotNull($refusal, 'APP_ENV ' . var_export($appEnv, true));
            self::assertStringContainsString('not test', $refusal);
        }
    }

    #[Test]
    public function a_named_connection_needs_its_own_test_database_named(): void
    {
        self::assertSame('DB_ANALYTICS_EU_TEST_DATABASE', TestDatabaseGuard::testDatabaseVariable('analytics-eu'));

        $unset = TestDatabaseGuard::refusal('analytics-eu', 'mysql', 'semitexa_test', ['APP_ENV' => 'test']);
        self::assertNotNull($unset);
        self::assertStringContainsString('DB_ANALYTICS_EU_TEST_DATABASE is not set', $unset);

        self::assertNull(TestDatabaseGuard::refusal('analytics-eu', 'mysql', 'analytics_test', ['APP_ENV' => 'test', 'DB_ANALYTICS_EU_TEST_DATABASE' => 'analytics_test']));
        self::assertNotNull(TestDatabaseGuard::refusal('analytics-eu', 'mysql', 'analytics', ['APP_ENV' => 'test', 'DB_ANALYTICS_EU_TEST_DATABASE' => 'analytics_test']));
    }

    #[Test]
    public function sqlite_passes_in_memory_or_under_the_temp_directory_only(): void
    {
        $env = ['APP_ENV' => 'test'];
        self::assertNull(TestDatabaseGuard::refusal('default', 'sqlite', '', $env, '/tmp'));
        self::assertNull(TestDatabaseGuard::refusal('default', 'sqlite', '/tmp/run-1/app.sqlite', $env, '/tmp'));

        $project = TestDatabaseGuard::refusal('default', 'sqlite', '/srv/app/var/database/semitexa.sqlite', $env, '/tmp');
        self::assertNotNull($project);
        self::assertStringContainsString('/srv/app/var/database/semitexa.sqlite', $project);

        // A sibling whose name only starts like the temp directory is outside it.
        self::assertNotNull(TestDatabaseGuard::refusal('default', 'sqlite', '/tmpfoo/app.sqlite', $env, '/tmp'));
    }

    /** test:run gives a project on SQLite a file under the project: orm:sync and PHPUnit run in containers of their own, which share no temp directory. */
    #[Test]
    public function sqlite_passes_on_the_file_test_run_gives_the_tests_and_on_no_other(): void
    {
        $site = $this->file('site.sqlite');
        $test = $this->file('site_test.sqlite');
        $env = ['APP_ENV' => 'test', 'DB_TEST_SQLITE_PATH' => $test];

        self::assertNull(TestDatabaseGuard::refusal('default', 'sqlite', $test, $env, '/nowhere'));
        self::assertStringContainsString($site, (string) TestDatabaseGuard::refusal('default', 'sqlite', $site, $env, '/nowhere'));
        self::assertNotNull(TestDatabaseGuard::refusal('default', 'sqlite', $test, ['APP_ENV' => 'dev'] + $env, '/nowhere'));

        // A named connection has a variable of its own and no default, as on MySQL.
        self::assertNotNull(TestDatabaseGuard::refusal('shop-stats', 'sqlite', $test, $env, '/nowhere'));
        self::assertNull(TestDatabaseGuard::refusal('shop-stats', 'sqlite', $test, ['APP_ENV' => 'test', 'DB_SHOP_STATS_TEST_SQLITE_PATH' => $test], '/nowhere'));
    }

    #[Test]
    public function the_default_sqlite_test_file_is_the_one_under_the_working_directory(): void
    {
        $file = $this->file(TestDatabaseGuard::DEFAULT_TEST_SQLITE_PATH);
        $previous = (string) getcwd();
        chdir($this->dir);
        try {
            self::assertNull(TestDatabaseGuard::refusal('default', 'sqlite', $file, ['APP_ENV' => 'test'], '/nowhere'));
            self::assertNotNull(TestDatabaseGuard::refusal('default', 'sqlite', $this->file('var/database/semitexa.sqlite'), ['APP_ENV' => 'test'], '/nowhere'));
        } finally {
            chdir($previous);
        }
    }

    private function file(string $name): string
    {
        $path = $this->dir . '/' . $name;
        @mkdir(dirname($path), 0o755, true);
        touch($path);

        return $path;
    }
}
