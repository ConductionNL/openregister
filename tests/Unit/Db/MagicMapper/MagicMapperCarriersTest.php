<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the MagicMapper argument carriers no test named: each
 * keeps what it is given, and the optional parts default to "none" (no id
 * filter, no uses filter, the default lock, a user lock, no forced unlock).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\FolderRecord;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLock;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectUnlock;
use OCA\OpenRegister\Db\MagicMapper\MagicPaginatedSearch;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchRequest;
use OCA\OpenRegister\Db\MagicMapper\RelationFieldMatch;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

class MagicMapperCarriersTest extends TestCase
{
    public function testSearchRequestDefaultsToNoIdAndNoUsesFilter(): void
    {
        $plain = new MagicSearchRequest(['_limit' => 5]);
        self::assertSame(['_limit' => 5], $plain->query);
        self::assertNull($plain->ids);
        self::assertNull($plain->uses);

        $narrow = new MagicSearchRequest(['_limit' => 5], ['a', 'b'], 'u-1');
        self::assertSame(['a', 'b'], $narrow->ids);
        self::assertSame('u-1', $narrow->uses);
    }

    public function testPaginatedSearchKeepsBothQueriesApart(): void
    {
        $search = new MagicPaginatedSearch(['_page' => 2], ['_count' => true]);
        self::assertSame(['_page' => 2], $search->searchQuery);
        self::assertSame(['_count' => true], $search->countQuery);
        self::assertNull($search->ids);
        self::assertNull($search->uses);

        $narrow = new MagicPaginatedSearch([], [], ['x'], 'u-2');
        self::assertSame(['x'], $narrow->ids);
        self::assertSame('u-2', $narrow->uses);
    }

    public function testLockDefaultsToAUserLockOfDefaultLength(): void
    {
        $entity = new ObjectEntity();
        $lock   = new MagicObjectLock($entity);
        self::assertSame($entity, $lock->entity);
        self::assertNull($lock->duration);
        self::assertNull($lock->process);
        self::assertNull($lock->runUuid);

        $runLock = new MagicObjectLock($entity, 60, 'import', 'run-1');
        self::assertSame(60, $runLock->duration);
        self::assertSame('import', $runLock->process);
        self::assertSame('run-1', $runLock->runUuid);
    }

    public function testUnlockDoesNotBreakAnotherHoldersLockByDefault(): void
    {
        $entity = new ObjectEntity();
        $unlock = new MagicObjectUnlock($entity);
        self::assertSame($entity, $unlock->entity);
        self::assertNull($unlock->runUuid);
        self::assertFalse($unlock->break);

        $forced = new MagicObjectUnlock($entity, 'run-1', true);
        self::assertSame('run-1', $forced->runUuid);
        self::assertTrue($forced->break);
    }

    public function testFolderRecordAndRelationMatchKeepTheirValues(): void
    {
        $first = new FolderRecord(null, '42');
        self::assertNull($first->expected);
        self::assertSame('42', $first->folderId);
        self::assertSame('41', (new FolderRecord('41', '42'))->expected);

        $match = new RelationFieldMatch('owner', 'uuid-9');
        self::assertSame('owner', $match->field);
        self::assertSame('uuid-9', $match->value);
    }
}
