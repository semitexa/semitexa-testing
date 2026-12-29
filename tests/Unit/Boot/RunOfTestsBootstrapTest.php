<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Boot;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Swoole\Runtime;
use Symfony\Component\Console\Terminal;

/** What bootstrap/phpunit.php gives every run, this one too (tk-orm-tests-leave-the-hooks-on). */
final class RunOfTestsBootstrapTest extends TestCase
{
    #[Test]
    #[RequiresPhpExtension('swoole')]
    public function a_console_test_survives_the_hooks_an_earlier_test_left_on(): void
    {
        $known = [];
        foreach (['width', 'height'] as $side) {
            $known[$side] = new \ReflectionProperty(Terminal::class, $side);
        }
        $was = array_map(static fn (\ReflectionProperty $side): mixed => $side->getValue(), $known);
        [$hooks, $option] = [Runtime::getHookFlags(), \Swoole\Coroutine::getOptions()['hook_flags'] ?? SWOOLE_HOOK_ALL];
        try {
            foreach ($known as $side) {
                $side->setValue(null, null);
            }
            Runtime::enableCoroutine(SWOOLE_HOOK_ALL);

            self::assertSame([80, 50], [(new Terminal())->getWidth(), (new Terminal())->getHeight()]);
        } finally {
            Runtime::enableCoroutine($hooks);
            // Co\run() hooks again only when it is told to after an explicit 0.
            \Swoole\Coroutine::set(['hook_flags' => $option]);
            foreach ($known as $side => $property) {
                $property->setValue(null, $was[$side]);
            }
        }
    }

    /** The size alone would not tell: without a terminal the console falls to the same one by itself. */
    #[Test]
    public function the_size_of_the_terminal_is_said_by_the_bootstrap(): void
    {
        self::assertSame(['80', '50'], [getenv('COLUMNS'), getenv('LINES')]);
    }

    /** On STDOUT it is lost in the buffer PHPUnit keeps a test's output in. */
    #[Test]
    public function a_fatal_error_of_a_run_is_told_on_stderr(): void
    {
        self::assertSame('stderr', ini_get('display_errors'));
    }
}
