<?php

declare(strict_types=1);

/**
 * Canonical PHPUnit bootstrap for Semitexa projects.
 *
 * Referenced from phpunit.xml.dist as:
 *
 *     bootstrap="vendor/semitexa/testing/bootstrap/phpunit.php"
 *
 * Responsibilities:
 *   1. Load Composer's autoloader.
 *   2. Register runtime PSR-4 mappings for local modules
 *      (src/modules/<Name>/src), so module classes load in tests.
 *   3. Register test PSR-4 mappings for local modules
 *      (src/modules/<Name>/tests).
 *   4. Clear an inherited SEMITEXA_AI_TRACE_ID so the test process is
 *      hermetic. AGENTS.md §4 tells agents to `export SEMITEXA_AI_TRACE_ID`
 *      at task start; if that leaks into PHPUnit, command-under-test runs
 *      append trace events into temp project roots and perturb asserted
 *      output (flaky failures). No test depends on an *inherited* id — the
 *      ones exercising the env fallback set and clear their own.
 *   5. Begin every test with Swoole's hooks off, whatever the one before it
 *      left ({@see \Semitexa\Testing\Boot\SwooleHooksOffBetweenTests}).
 *
 * Test namespace registration intentionally lives here — never in root
 * composer autoload.files — to keep production runtime free of test
 * mappings. The runtime registrar is invoked here as well so unit tests
 * that don't bootstrap the framework container can still load module
 * classes.
 *
 * Both registrars are idempotent.
 */

(static function (): void {
    // Enforce the codebase-wide UTC assumption in the test process too — the
    // runtime sets it in ContainerFactory::create(), but many unit tests
    // construct DateTimeImmutable without building a container, so a CI/dev
    // box on a non-UTC php.ini would otherwise make date-sensitive assertions
    // pass or fail by the machine's offset.
    date_default_timezone_set('UTC');

    // Hermeticity: no test may inherit an ambient agent trace id (see responsibility 4).
    putenv('SEMITEXA_AI_TRACE_ID');
    unset($_ENV['SEMITEXA_AI_TRACE_ID'], $_SERVER['SEMITEXA_AI_TRACE_ID']);

    // Nor the machine-wide agent presence store the app container mounts: a test
    // that chdirs into a fixture root and joins would list a fake agent, holding
    // a fake task, to every agent on the machine for 15 minutes. Nor the session
    // bin/semitexa now derives for every agent (ai:verify runs PHPUnit under it):
    // a fixture registry would adopt the real session's id, or refuse claims
    // because that session is missing from the fixture store.
    foreach (['SEMITEXA_AGENTS_DIR', 'SEMITEXA_HOST_PROJECT_ROOT', 'SEMITEXA_AGENT_SESSION', 'SEMITEXA_AGENT_IMPLICIT'] as $presenceVar) {
        putenv($presenceVar);
        unset($_ENV[$presenceVar], $_SERVER[$presenceVar]);
    }

    // Hermeticity of the log: tests write their own file, never the application's.
    // MEASURED 2026-09-17: all 400 ERROR lines in var/log/app.log came from test runs
    // (fail-closed guards exercised on purpose), so `ai:ask logs --level=ERROR` could
    // not show a real failure. Unconditional on purpose: an operator's LOG_FILE names
    // the application log, which is exactly where test output must not land.
    // SEMITEXA_TEST_LOG_FILE moves it; the path is project-relative, like LOG_FILE.
    $testLogFile = getenv('SEMITEXA_TEST_LOG_FILE');
    $testLogFile = is_string($testLogFile) && $testLogFile !== '' ? $testLogFile : 'var/log/test.log';
    putenv('LOG_FILE=' . $testLogFile);
    $_ENV['LOG_FILE'] = $_SERVER['LOG_FILE'] = $testLogFile;

    // `bin/semitexa test:run` runs the whole repo (5000+ tests) in ONE phpunit
    // process; PHPUnit retains per-test state, so the default 128M exhausts
    // mid-run (a fatal that aborts before the summary, skipping the E2E phase).
    // Raise the ceiling here so every run gets the headroom; never lower an
    // explicit unlimited.
    if (ini_get('memory_limit') !== '-1') {
        ini_set('memory_limit', '2G');
    }

    // The console asks `stty` for the terminal's size in a process of its own, and once a test has turned
    // Swoole's hooks on, starting one outside a coroutine is a fatal error that ends the run. The size it
    // takes without a terminal, said here, is never asked for, and is the same on every machine.
    foreach (['COLUMNS' => '80', 'LINES' => '50'] as $name => $size) {
        putenv($name . '=' . $size);
        $_ENV[$name] = $_SERVER[$name] = $size;
    }

    // PHPUnit keeps a test's output in a buffer, and a fatal error printed there is lost with it: the run
    // ended with 255 and no word of why (tk-orm-tests-leave-the-hooks-on). STDERR has no buffer.
    ini_set('display_errors', 'stderr');

    $autoload = null;
    $candidates = [];

    $cwd = getcwd();
    if (is_string($cwd) && $cwd !== '') {
        $candidates[] = $cwd . '/vendor/autoload.php';
    }
    if (isset($_SERVER['PWD']) && is_string($_SERVER['PWD']) && $_SERVER['PWD'] !== '') {
        $candidates[] = $_SERVER['PWD'] . '/vendor/autoload.php';
    }

    $current = __DIR__;
    for ($i = 0; $i < 8; $i++) {
        $candidates[] = $current . '/vendor/autoload.php';
        $parent = \dirname($current);
        if ($parent === $current) {
            break;
        }
        $current = $parent;
    }

    foreach (array_values(array_unique($candidates)) as $candidate) {
        if (is_file($candidate)) {
            $autoload = $candidate;
            break;
        }
    }

    if ($autoload === null) {
        \fwrite(\STDERR, "[semitexa-testing/bootstrap/phpunit.php] vendor/autoload.php not found.\n");
        exit(1);
    }

    require_once $autoload;

    \Semitexa\Core\Boot\LocalModuleAutoloadRegistrar::register();
    \Semitexa\Testing\Boot\LocalModuleTestAutoloadRegistrar::register();
    \Semitexa\Testing\Boot\SwooleHooksOffBetweenTests::register();

    // A MySQL host this process cannot even resolve is a run outside the
    // stack: `vendor/bin/phpunit` on the host, where DB_HOST=mysql names a
    // compose service. It used to go on and fail 9 to 16 tests with DNS errors
    // that read like broken code (bench-host-phpunit-db). Said once, at once.
    $outsideTheStack = \Semitexa\Testing\Boot\TestDatabaseHost::unresolvable();
    if ($outsideTheStack !== null) {
        \fwrite(\STDERR, $outsideTheStack . "\n");
        exit(1);
    }
})();
