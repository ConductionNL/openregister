<?php

/**
 * MagicMapper::appendToRelationsColumn writes through the table's relations column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The uuid an object points at is added to the pointed-at row's `_relations`, once.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRelationsTable::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MagicMapperAppendToRelationsColumnTest extends TestCase {

	/**
	 * What the builders were told: table, set columns and values.
	 *
	 * @var array<int, string>
	 */
	private array $log = [];

	/**
	 * Append on a mapper whose table holds the given stored relations (null: no live row).
	 *
	 * @param string|null $stored The `_relations` column of the row, null when there is no row.
	 *
	 * @return int Rows updated.
	 */
	private function append(?string $stored): int {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->builder($stored));

		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(MagicMapper::class, 'db'))->setValue($mapper, $db);

		return (int)(new ReflectionMethod(MagicMapper::class, 'appendToRelationsColumn'))->invoke($mapper, 'openregister_table_1_2', 'u-target', 'u-source');
	}//end append()

	/**
	 * A builder that records the table and the set values and answers the stored row.
	 *
	 * @param string|null $stored The stored relations, null when there is no row.
	 *
	 * @return IQueryBuilder
	 */
	private function builder(?string $stored): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => (string)$value);
		foreach (['select', 'where', 'andWhere', 'setMaxResults'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('from')->willReturnCallback(function (string $table) use ($qb): IQueryBuilder {
			$this->log[] = 'read '.$table;
			return $qb;
		});
		$qb->method('update')->willReturnCallback(function (string $table) use ($qb): IQueryBuilder {
			$this->log[] = 'update '.$table;
			return $qb;
		});
		$qb->method('set')->willReturnCallback(function (string $column, $value) use ($qb): IQueryBuilder {
			if ($column === '_relations') {
				$this->log[] = 'set '.$column.' '.$value;
			}

			return $qb;
		});

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($stored === null ? false : ['_relations' => $stored]);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturn(1);

		return $qb;
	}//end builder()

	public function testTheRelatedUuidIsAddedToTheRowsRelations(): void {
		$this->assertSame(1, $this->append(stored: '["u-other"]'));
		$this->assertSame(
			['read openregister_table_1_2', 'update openregister_table_1_2', 'set _relations ["u-other","u-source"]'],
			$this->log
		);
	}//end testTheRelatedUuidIsAddedToTheRowsRelations()

	public function testAUuidAlreadyListedIsNotWrittenAgain(): void {
		$this->assertSame(0, $this->append(stored: '["u-source"]'));
		$this->assertSame(['read openregister_table_1_2'], $this->log);
	}//end testAUuidAlreadyListedIsNotWrittenAgain()

	public function testWithoutALiveRowNothingIsWritten(): void {
		$this->assertSame(0, $this->append(stored: null));
		$this->assertSame(['read openregister_table_1_2'], $this->log);
	}//end testWithoutALiveRowNothingIsWritten()
}//end class
