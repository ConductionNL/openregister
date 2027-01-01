<?php

/**
 * An insert returns the magic row's own `_id`, not the object index's.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * lastInsertId() is session-scoped on PostgreSQL (lastval()) and MySQL
 * (LAST_INSERT_ID()). The object index inserts into its own table right after
 * the magic row, so the id must be read before that: read after it, a save
 * reported the index row's id and queued its text extraction under an id that
 * belongs to another object (seen live on NC 34 + PostgreSQL 16: returned 354,
 * stored `_id` 305).
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
class MagicInsertReturnsItsOwnIdTest extends TestCase {

	public function testTheIdIsReadBeforeTheObjectIndexInserts(): void {
		$lastval = 0;

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('insert')->willReturnSelf();
		$qb->method('setValue')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturn('?');
		$qb->method('executeStatement')->willReturnCallback(function () use (&$lastval): int {
			$lastval = 305;
			return 1;
		});

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('lastInsertId')->willReturnCallback(function () use (&$lastval): int {
			return $lastval;
		});

		$index = $this->createMock(ObjectIndexMapper::class);
		$index->expects($this->once())->method('record')->willReturnCallback(function () use (&$lastval): void {
			$lastval = 354;
		});

		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		$this->setPrivate(object: $mapper, name: 'db', value: $db);
		$this->setPrivate(object: $mapper, name: 'objectIndex', value: $index);
		(new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper)->liveRowOnlyWrites = [];

		$insert = new \ReflectionMethod(MagicMapper::class, 'insertObjectInRegisterSchemaTable');
		$id = $insert->invoke($mapper, ['_uuid' => '11111111-2222-3333-4444-555555555555', '_name' => 'one'], 'openregister_table_28_43');

		$this->assertSame(305, $id);
	}//end testTheIdIsReadBeforeTheObjectIndexInserts()

	private function setPrivate(object $object, string $name, mixed $value): void {
		MagicMapperFields::set($name, $object, $value);
	}//end setPrivate()
}//end class
