<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Boot;

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Swoole\Coroutine;
use Swoole\Runtime;

/**
 * Both tests are one check: the first leaves the hooks on, as a test that forgets them does, the second starts a process.
 */
final class SwooleHooksOffBetweenTestsTest extends TestCase
{
    #[Test]
    public function a_test_turns_the_hooks_on_and_puts_nothing_back(): void
    {
        self::assertSame(0, Runtime::getHookFlags());

        Runtime::enableCoroutine(SWOOLE_HOOK_ALL);

        self::assertSame(SWOOLE_HOOK_ALL, Runtime::getHookFlags());
    }

    #[Test]
    #[Depends('a_test_turns_the_hooks_on_and_puts_nothing_back')]
    public function the_next_one_begins_without_hooks_and_a_coroutine_hooks_all_again(): void
    {
        self::assertSame(0, Runtime::getHookFlags(), 'who asks is told this is no worker');

        // A hooked proc_open() is a fatal error here, outside a coroutine.
        $process = proc_open([PHP_BINARY, '-r', 'echo 1;'], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        self::assertSame('1', stream_get_contents($pipes[1]));
        proc_close($process);

        $hooks = null;
        Coroutine\run(static function () use (&$hooks): void {
            $hooks = Runtime::getHookFlags();
        });
        self::assertSame(SWOOLE_HOOK_ALL, $hooks);
    }
}
