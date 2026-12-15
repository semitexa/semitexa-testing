<?php

declare(strict_types=1);

namespace Semitexa\Testing\Traits;

use Semitexa\Core\Auth\AuthContextInterface;
use Semitexa\Core\Auth\AuthenticatableInterface;
use Semitexa\Core\Lifecycle\CarriedContext;
use Semitexa\Core\Lifecycle\PerRequestStateRegistry;
use Semitexa\Orm\Query\AmbientOwner;

/**
 * Run code as one signed-in account, for a test of #[OwnerScoped] data: what
 * the code reads and writes through the ORM is that account's, as in a request
 * the account made.
 *
 *     final class NotesIsolationTest extends TestCase
 *     {
 *         use ActsAsAccount;
 *
 *         #[Test]
 *         public function one_account_never_reads_another_s_notes(): void
 *         {
 *             $this->asAccount('anna', fn () => $this->notes->add('Anna\'s'));
 *             self::assertSame([], $this->asAccount('bohdan', fn () => $this->notes->titles()));
 *         }
 *     }
 *
 * Outside asAccount() nobody is signed in, so an owner-scoped query refuses to
 * run. The first binding in a process registers the owner with the request
 * lifecycle, as a worker's first request does; asAccount() undoes that
 * registration afterwards, so the suite around the test sees what it saw.
 * Calls do not nest: one account at a time.
 */
trait ActsAsAccount
{
    /**
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    protected function asAccount(string $accountId, \Closure $work): mixed
    {
        $registered = new \ReflectionProperty(AmbientOwner::class, 'registered');
        $keys = new \ReflectionProperty(CarriedContext::class, 'keys');
        $resetters = new \ReflectionProperty(PerRequestStateRegistry::class, 'resetters');
        $saved = [$registered->getValue(), $keys->getValue(), $resetters->getValue()];
        if (AmbientOwner::accountId() !== null) {
            throw new \LogicException('asAccount() does not nest: an account is already signed in here.');
        }

        AmbientOwner::bind(self::signedIn($accountId));
        try {
            return $work();
        } finally {
            AmbientOwner::clear();
            $registered->setValue(null, $saved[0]);
            $keys->setValue(null, $saved[1]);
            $resetters->setValue(null, $saved[2]);
        }
    }

    /** An account signed in with no request behind it. */
    private static function signedIn(string $accountId): AuthContextInterface
    {
        if (trim($accountId) === '') {
            throw new \InvalidArgumentException('An account id is not blank.');
        }
        $user = new class ($accountId) implements AuthenticatableInterface {
            public function __construct(private readonly string $id) {}

            public function getId(): string
            {
                return $this->id;
            }

            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): mixed
            {
                return $this->id;
            }
        };

        return new class ($user) implements AuthContextInterface {
            public function __construct(private ?AuthenticatableInterface $user) {}

            public function getUser(): ?AuthenticatableInterface
            {
                return $this->user;
            }

            public function isGuest(): bool
            {
                return $this->user === null;
            }

            public function setUser(?AuthenticatableInterface $user): void
            {
                $this->user = $user;
            }

            public static function get(): ?AuthContextInterface
            {
                return null;
            }

            public static function getOrFail(): AuthContextInterface
            {
                throw new \LogicException('A test account has no ambient context.');
            }
        };
    }
}
