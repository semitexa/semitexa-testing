<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Traits;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use Semitexa\Core\Attribute\AsService;
use Semitexa\Core\Attribute\ImpliesService;
use Semitexa\Core\Contract\InitializesAfterInjectionInterface;
use Semitexa\Testing\Traits\BuildsContainerManagedObjects;

interface BuilderFixtureClockInterface
{
    public function now(): string;
}

#[AsService]
final class BuilderFixtureService
{
    protected BuilderFixtureClockInterface $clock;

    public function stamp(): string
    {
        return 'at ' . $this->clock->now();
    }
}

#[AsService]
final class BuilderFixtureInitialising implements InitializesAfterInjectionInterface
{
    public bool $initialized = false;

    public function initialize(): void
    {
        $this->initialized = true;
    }
}

/** A tool: the container that runs it builds it, so a test may too. */
#[\Semitexa\Core\Tool\AsTool(name: 'builder-fixture-tool')]
final class BuilderFixtureTool
{
    #[\Semitexa\Core\Attribute\InjectAsReadonly]
    protected BuilderFixtureClockInterface $clock;

    public function stamp(): string
    {
        return 'at ' . $this->clock->now();
    }
}

/** The same tool attribute spelled in another case: PHP resolves it to the same class. */
// @phpstan-ignore class.nameCase (the other spelling is what this fixture tests)
#[\semitexa\core\tool\astool(name: 'builder-fixture-tool-lowercase')]
final class BuilderFixtureToolSpelledLowercase
{
    #[\Semitexa\Core\Attribute\InjectAsReadonly]
    protected BuilderFixtureClockInterface $clock;

    public function stamp(): string
    {
        return 'at ' . $this->clock->now();
    }
}

/** An attribute of some package whose carriers are services, as #[AsLlmProvider] of semitexa/llm is. */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BuilderFixtureMakesAService implements ImpliesService
{
}

/** One that says nothing of the kind. */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BuilderFixtureLabel
{
}

#[BuilderFixtureMakesAService]
final class BuilderFixtureServiceByImplication
{
    #[\Semitexa\Core\Attribute\InjectAsReadonly]
    protected BuilderFixtureClockInterface $clock;

    public function stamp(): string
    {
        return 'at ' . $this->clock->now();
    }
}

#[BuilderFixtureLabel]
final class BuilderFixtureLabelled
{
}

/** Deliberately not container-managed: a value object with a real constructor. */
final readonly class BuilderFixtureValueObject
{
    public function __construct(public string $name)
    {
    }
}

final class BuildsContainerManagedObjectsTest extends TestCase
{
    use BuildsContainerManagedObjects;

    #[Test]
    public function it_builds_a_service_with_a_substituted_collaborator(): void
    {
        $service = $this->createWithDependencies(BuilderFixtureService::class, [
            'clock' => new class implements BuilderFixtureClockInterface {
                public function now(): string
                {
                    return 'noon';
                }
            },
        ]);

        self::assertSame('at noon', $service->stamp());
    }

    #[Test]
    public function it_runs_initialize_because_the_container_does(): void
    {
        $service = $this->createWithDependencies(BuilderFixtureInitialising::class);

        self::assertTrue(
            $service->initialized,
            'a test that skips initialize() exercises a state the runtime never produces',
        );
    }

    #[Test]
    public function it_builds_a_tool_because_its_runner_does(): void
    {
        $tool = $this->createWithDependencies(BuilderFixtureTool::class, [
            'clock' => new class implements BuilderFixtureClockInterface {
                public function now(): string
                {
                    return 'noon';
                }
            },
        ]);

        self::assertSame('at noon', $tool->stamp());
    }

    #[Test]
    public function it_builds_a_tool_whose_attribute_is_spelled_in_another_case(): void
    {
        $tool = $this->createWithDependencies(BuilderFixtureToolSpelledLowercase::class, [
            'clock' => new class implements BuilderFixtureClockInterface {
                public function now(): string
                {
                    return 'noon';
                }
            },
        ]);

        self::assertSame('at noon', $tool->stamp());
    }

    #[Test]
    public function it_builds_what_an_attribute_of_another_package_makes_a_service(): void
    {
        $service = $this->createWithDependencies(BuilderFixtureServiceByImplication::class, [
            'clock' => new class implements BuilderFixtureClockInterface {
                public function now(): string
                {
                    return 'noon';
                }
            },
        ]);

        self::assertSame('at noon', $service->stamp());
    }

    #[Test]
    public function it_refuses_a_class_whose_attribute_makes_it_no_service(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/BuilderFixtureLabelled is not container-managed/');

        $this->createWithDependencies(BuilderFixtureLabelled::class);
    }

    #[Test]
    public function it_refuses_a_value_object(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/is not container-managed.*It has a constructor/s');

        $this->createWithDependencies(BuilderFixtureValueObject::class, ['name' => 'x']);
    }

    #[Test]
    public function it_refuses_a_substitute_for_a_property_that_does_not_exist(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('/has no property \$nope/');

        $this->createWithDependencies(BuilderFixtureService::class, ['nope' => 1]);
    }
}
