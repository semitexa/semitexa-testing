<?php

declare(strict_types=1);

namespace Semitexa\Testing;

use Semitexa\Core\Attribute\Capability;

/**
 * What this package offers, for the capability catalog.
 *
 * Without this the package is invisible to anyone whose project has not
 * installed it - which is precisely the audience worth telling, since they are
 * the ones about to build it by hand. The convention is one `Capabilities` class
 * per package: a definite place to look, and a definite place for a guard to
 * check.
 *
 * Nothing reads this at runtime.
 */
#[Capability(
    id: 'testing.payload-contracts',
    summary: 'Automated payload and contract testing: strategies and profiles that exercise a route from its declared types.',
    useWhen: 'Routes carry typed payload and resource contracts you want held to over time.',
    avoidWhen: 'The logic under test is a pure function - a plain unit test is closer to it.',
    replaces: [
        'a hand-written request per field, rewritten whenever the payload changes',
        'trusting that a typed payload cannot be violated by a real client',
    ],
)]
#[Capability(
    id: 'testing.container-managed',
    summary: 'createWithDependencies() builds one service, handler, listener or command for a unit test, with the substitutes you name in place of what the container injects.',
    useWhen: 'A unit test needs a class that takes its dependencies through injected properties.',
    avoidWhen: 'The container does not build the class (a domain model, a DTO, a payload, a value object): call its constructor. The helper takes a class by its attribute, such as #[AsService], and refuses any other.',
    replaces: [
        'a method such as bindDependencies() or withCollaborators() that production code carries for its test alone',
        'constructor parameters on a service, added so that a test can pass them',
        'a new ReflectionProperty() line in the test for every dependency',
    ],
    usage: <<<'USAGE'
        use PHPUnit\Framework\Attributes\Test;
        use PHPUnit\Framework\TestCase;
        use Semitexa\Testing\Traits\BuildsContainerManagedObjects;

        final class InvoiceTotalsTest extends TestCase
        {
            use BuildsContainerManagedObjects;

            #[Test]
            public function the_rate_of_the_country_is_added(): void
            {
                // Property name => substitute. After them initialize() runs, as in the container,
                // when the class implements InitializesAfterInjectionInterface.
                $totals = $this->createWithDependencies(InvoiceTotals::class, ['rates' => new FixedRates(['UA' => 20])]);

                self::assertSame(120, $totals->withTax(100, 'UA'));
            }
        }
        USAGE,
)]
final class Capabilities
{
}
