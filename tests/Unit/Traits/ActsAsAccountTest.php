<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Unit\Traits;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Semitexa\Core\Lifecycle\PerRequestStateRegistry;
use Semitexa\Orm\Domain\Model\ConnectionConfig;
use Semitexa\Orm\Domain\Enum\ResourceChangeOperation;
use Semitexa\Orm\Exception\OwnerScopeMissingException;
use Semitexa\Orm\OrmManager;
use Semitexa\Orm\Query\AmbientOwner;
use Semitexa\Testing\Tests\Fixture\Owner\OwnedNoteResource;
use Semitexa\Testing\Traits\ActsAsAccount;

/** asAccount() signs one account in for owner-scoped data, then leaves nobody signed in and the lifecycle as it was. */
final class ActsAsAccountTest extends TestCase
{
    use ActsAsAccount;

    private OrmManager $orm;

    protected function setUp(): void
    {
        $this->orm = new OrmManager(config: new ConnectionConfig(driver: 'sqlite', sqliteMemory: true));
        $this->orm->getAdapter()->execute('CREATE TABLE testing_owned_note (id TEXT PRIMARY KEY, owner_id TEXT NOT NULL, title TEXT NOT NULL)');
    }

    #[Test]
    public function an_account_reads_its_own_rows_and_none_of_another_s(): void
    {
        $this->asAccount('anna', fn (): object => $this->add('n1', 'Anna\'s'));
        $this->asAccount('bohdan', fn (): object => $this->add('n2', 'Bohdan\'s'));

        self::assertSame(['Anna\'s'], $this->asAccount('anna', fn (): array => $this->titles()));
        self::assertSame(['Bohdan\'s'], $this->asAccount('bohdan', fn (): array => $this->titles()));
        self::assertSame([], $this->asAccount('carol', fn (): array => $this->titles()));
    }

    #[Test]
    public function the_write_is_stamped_with_the_account_whatever_it_says(): void
    {
        $this->asAccount('anna', fn (): object => $this->add('n1', 'Anna\'s', ownerId: 'bohdan'));

        $owners = $this->orm->getAdapter()->execute('SELECT owner_id FROM testing_owned_note')->fetchAll();
        self::assertSame('anna', $owners[0]['owner_id'] ?? null);
    }

    #[Test]
    public function outside_it_nobody_is_signed_in(): void
    {
        $this->asAccount('anna', fn (): object => $this->add('n1', 'Anna\'s'));

        self::assertNull(AmbientOwner::accountId());
        $this->expectException(OwnerScopeMissingException::class);
        $this->titles();
    }

    #[Test]
    public function the_request_lifecycle_is_left_as_it_was(): void
    {
        $before = PerRequestStateRegistry::registeredNames();
        $registered = (new \ReflectionProperty(AmbientOwner::class, 'registered'))->getValue();

        $this->asAccount('anna', fn (): array => $this->titles());

        self::assertSame($before, PerRequestStateRegistry::registeredNames());
        self::assertSame($registered, (new \ReflectionProperty(AmbientOwner::class, 'registered'))->getValue());
    }

    #[Test]
    public function calls_do_not_nest(): void
    {
        $this->expectException(\LogicException::class);
        $this->asAccount('anna', fn (): mixed => $this->asAccount('bohdan', fn (): array => []));
    }

    private function add(string $id, string $title, string $ownerId = ''): object
    {
        return $this->orm->getAggregateWriteEngine()->write(ResourceChangeOperation::Insert, new OwnedNoteResource($id, $ownerId, $title));
    }

    /** @return list<string> */
    private function titles(): array
    {
        $titles = [];
        foreach ($this->orm->query(OwnedNoteResource::class)->fetchAll() as $note) {
            self::assertInstanceOf(OwnedNoteResource::class, $note);
            $titles[] = $note->title;
        }

        return $titles;
    }
}
