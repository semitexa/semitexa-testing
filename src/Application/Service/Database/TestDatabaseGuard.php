<?php

declare(strict_types=1);

namespace Semitexa\Testing\Application\Service\Database;

/**
 * Says why RefreshesTables must not empty tables on this connection, or
 * nothing when it may (tk-refresh-tables-refuses-a-non-test-database).
 *
 * The trait used to empty whatever database the environment named: a test run
 * from `vendor/bin/phpunit` in the app container, where DB_DATABASE is the one
 * the developer works in, truncated that. Both must now hold:
 *
 *  1. APP_ENV is test, as `bin/semitexa test:run` and ai:verify's PHPUnit
 *     targets set it;
 *  2. the connection is on the test database. On MySQL that is the database the
 *     server names (DATABASE()), compared with DB_TEST_DATABASE (default
 *     semitexa_test; DB_<NAME>_TEST_DATABASE for a named connection, which has
 *     no default). On SQLite it is an in-memory database, a file under the
 *     system temp directory, or the file `bin/semitexa test:run` gives the tests
 *     (DB_TEST_SQLITE_PATH, default var/database/semitexa_test.sqlite), never the
 *     project's own file.
 *
 * The name is asked of the server, not taken from the configuration: what the
 * configuration says is what went wrong.
 */
final class TestDatabaseGuard
{
    public const DEFAULT_TEST_DATABASE = 'semitexa_test';

    /** The file the tests of a project on SQLite run on, as docker-compose.test.yml names it. */
    public const DEFAULT_TEST_SQLITE_PATH = 'var/database/semitexa_test.sqlite';

    /** The variable that names the file of a connection's test database on SQLite. */
    public static function testSqliteVariable(string $connectionName): string
    {
        return $connectionName === 'default'
            ? 'DB_TEST_SQLITE_PATH'
            : 'DB_' . strtoupper(str_replace('-', '_', $connectionName)) . '_TEST_SQLITE_PATH';
    }

    /** The variable that names a connection's test database. */
    public static function testDatabaseVariable(string $connectionName): string
    {
        return $connectionName === 'default'
            ? 'DB_TEST_DATABASE'
            : 'DB_' . strtoupper(str_replace('-', '_', $connectionName)) . '_TEST_DATABASE';
    }

    /**
     * @param string $driver the adapter's driver: sqlite, or a MySQL one
     * @param string|null $current the database the server says it is on; for SQLite the main file, '' in memory
     * @param array<string, string|null> $env APP_ENV and the two test database variables
     */
    public static function refusal(string $connectionName, string $driver, ?string $current, array $env, ?string $tempDir = null): ?string
    {
        $appEnv = strtolower(trim((string) ($env['APP_ENV'] ?? '')));
        if ($appEnv !== 'test') {
            return sprintf(
                "APP_ENV is '%s', not test: RefreshesTables empties tables only in a test run, so the '%s' connection was left as it is. Run the tests with bin/semitexa test:run.",
                $env['APP_ENV'] ?? '(unset)',
                $connectionName,
            );
        }

        if (strtolower($driver) === 'sqlite') {
            $test = trim((string) ($env[self::testSqliteVariable($connectionName)] ?? ''));
            if ($test === '' && $connectionName === 'default') {
                $test = self::DEFAULT_TEST_SQLITE_PATH;
            }

            return self::sqliteRefusal($connectionName, (string) $current, $test, $tempDir ?? sys_get_temp_dir());
        }

        $variable = self::testDatabaseVariable($connectionName);
        $expected = trim((string) ($env[$variable] ?? ''));
        if ($expected === '' && $connectionName === 'default') {
            $expected = self::DEFAULT_TEST_DATABASE;
        }
        if ($expected === '') {
            return sprintf(
                "%s is not set: RefreshesTables empties the '%s' connection only when that names its test database, so it was left as it is.",
                $variable,
                $connectionName,
            );
        }
        if ($current === null || $current !== $expected) {
            return sprintf(
                "The '%s' connection is on '%s', not the test database '%s' (%s): RefreshesTables left it as it is. Run the tests with bin/semitexa test:run, which points them at the test database.",
                $connectionName,
                $current ?? '(none)',
                $expected,
                $variable,
            );
        }

        return null;
    }

    private static function sqliteRefusal(string $connectionName, string $file, string $testFile, string $tempDir): ?string
    {
        if ($file === '') {
            return null;
        }
        $temp = rtrim(realpath($tempDir) ?: $tempDir, '/') . '/';
        $path = realpath($file) ?: $file;
        if (str_starts_with($path, $temp)) {
            return null;
        }
        // A relative path is taken from the working directory, as SQLite took it to open the file.
        if ($testFile !== '' && realpath($testFile) === $path) {
            return null;
        }

        return sprintf(
            "The '%s' connection is the SQLite file %s, outside %s and not the test database's file (%s, %s): RefreshesTables left it as it is. Run the tests with bin/semitexa test:run, which gives them a file of their own.",
            $connectionName,
            $path,
            $temp,
            self::testSqliteVariable($connectionName),
            $testFile === '' ? 'not set' : $testFile,
        );
    }
}
