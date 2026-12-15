<?php

declare(strict_types=1);

namespace Semitexa\Testing\Tests\Fixture\Owner;

use Semitexa\Orm\Adapter\MySqlType;
use Semitexa\Orm\Attribute\Column;
use Semitexa\Orm\Attribute\FromTable;
use Semitexa\Orm\Attribute\OwnerScoped;
use Semitexa\Orm\Attribute\PrimaryKey;

/** A row that belongs to one account, for ActsAsAccountTest. */
#[FromTable(name: 'testing_owned_note')]
#[OwnerScoped(column: 'owner_id')]
final readonly class OwnedNoteResource
{
    public function __construct(
        #[PrimaryKey(strategy: 'manual')]
        #[Column(type: MySqlType::Varchar, length: 36)]
        public string $id,
        #[Column(name: 'owner_id', type: MySqlType::Varchar, length: 64)]
        public string $ownerId,
        #[Column(type: MySqlType::Varchar, length: 200)]
        public string $title,
    ) {}
}
