<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Database;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Semitexa\Testing\Application\Service\Database\TestDatabaseGuard;

final class TestDatabaseGuardTest extends TestCase
{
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
}
