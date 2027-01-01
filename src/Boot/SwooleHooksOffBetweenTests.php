<?php

declare(strict_types=1);

namespace Semitexa\Testing\Boot;

use PHPUnit\Event\EventFacadeIsSealedException;
use PHPUnit\Event\Facade;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use Swoole\Coroutine;
use Swoole\Runtime;

/**
 * Every test begins with Swoole's hooks off, whatever the one before it did. Measured on Swoole 6, outside a coroutine:
 *
 * - enableCoroutine() leaves the process hooked, and a proc_open() is then a fatal error that ends the whole run;
 * - Coroutine\run() takes its hooks off at its end, and leaves them in the option. getHookFlags() tells of the option: code
 *   that asks it whether this is a worker or a command takes the next test for a worker's.
 *
 * Each test that did either had to put both back itself. Some did not, and about thirty put back all the hooks in the
 * option, which is the second of these again.
 */
final readonly class SwooleHooksOffBetweenTests implements PreparationStartedSubscriber
{
    private function __construct(private ?int $option) {}

    public static function register(): void
    {
        if (!class_exists(Runtime::class)) {
            return;
        }
        try {
            Facade::instance()->registerSubscriber(new self(self::option()));
        } catch (EventFacadeIsSealedException) {
            // The process of one test run apart: there is no next one in it.
        }
    }

    public function notify(PreparationStarted $event): void
    {
        // In this order: enableCoroutine() writes the option too, and a run() after a 0 there would hook nothing.
        Runtime::enableCoroutine(0);
        Coroutine::set(['hook_flags' => $this->option]);
    }

    /** What the next run() hooks with; null where nobody has said, and then it hooks all. */
    private static function option(): ?int
    {
        $option = (Coroutine::getOptions() ?? [])['hook_flags'] ?? null;

        return is_int($option) ? $option : null;
    }
}
