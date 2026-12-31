<?php

/**
 * OpenRegister - SchemaCacheTable reads, writes and deletes one schema cache row.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use DateTime;
use OCA\OpenRegister\Service\Schemas\SchemaCacheSlot;
use OCA\OpenRegister\Service\Schemas\SchemaCacheTable;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaCacheSlot::class)]
final class SchemaCacheTableTest extends TestCase {

	/**
	 * Every statement the table built, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $statements = [];

	/**
	 * What executeStatement answers, per statement kind.
	 *
	 * @var array<string, int>
	 */
	private array $affected = ['update' => 0, 'insert' => 1, 'delete' => 3];

	/**
	 * The row a select fetches.
	 *
	 * @var mixed
	 */
	private mixed $fetched = false;

	/**
	 * The table under test.
	 *
	 * @var SchemaCacheTable
	 */
	private SchemaCacheTable $table;

	/**
	 * Wire the table on a recording connection.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$this->table = new SchemaCacheTable($db);
	}

	/**
	 * A fresh row reads as its decoded JSON, selected by schema and key.
	 *
	 * @return void
	 */
	public function testAFreshRowReadsAsItsDecodedValue(): void {
		$this->fetched = ['cache_data' => '{"a":[1,2]}', 'expires' => (new DateTime('+1 hour'))->format('Y-m-d H:i:s')];

		$this->assertSame(['a' => [1, 2]], $this->table->read(new SchemaCacheSlot(schemaId: 4, cacheKey: 'properties')));
		$this->assertSame(['select'], array_column($this->statements, 'kind'));
		$this->assertSame([4, 'properties'], $this->statements[0]['eq']);
	}

	/**
	 * A row without an expiry never expires.
	 *
	 * @return void
	 */
	public function testARowWithoutExpiryIsRead(): void {
		$this->fetched = ['cache_data' => '"x"', 'expires' => null];

		$this->assertSame('x', $this->table->read(new SchemaCacheSlot(schemaId: 4, cacheKey: 'k')));
	}

	/**
	 * A missing row is a miss and deletes nothing.
	 *
	 * @return void
	 */
	public function testAMissingRowIsAMiss(): void {
		$this->assertNull($this->table->read(new SchemaCacheSlot(schemaId: 4, cacheKey: 'k')));
		$this->assertSame(['select'], array_column($this->statements, 'kind'));
	}

	/**
	 * An expired row is a miss and is deleted.
	 *
	 * @return void
	 */
	public function testAnExpiredRowIsAMissAndDeleted(): void {
		$this->fetched = ['cache_data' => '{"a":1}', 'expires' => '2000-01-01 00:00:00'];

		$this->assertNull($this->table->read(new SchemaCacheSlot(schemaId: 9, cacheKey: 'configuration')));
		$this->assertSame(['select', 'delete'], array_column($this->statements, 'kind'));
		$this->assertSame([9, 'configuration'], $this->statements[1]['eq']);
	}

	/**
	 * A first write updates nothing, then inserts the row with its expiry after the TTL.
	 *
	 * @return void
	 */
	public function testAFirstWriteInsertsAfterAnEmptyUpdate(): void {
		$this->table->write(new SchemaCacheSlot(schemaId: 5, cacheKey: 'properties'), ['p' => 1], 120);

		$this->assertSame(['update', 'insert'], array_column($this->statements, 'kind'));
		$values = $this->statements[1]['values'];
		$this->assertSame(5, $values['schema_id']);
		$this->assertSame('properties', $values['cache_key']);
		$this->assertSame('{"p":1}', $values['cache_data']);
		$this->assertSame($values['created'], $values['updated']);
		$this->assertSame(120, $values['expires']->getTimestamp() - $values['created']->getTimestamp());
	}

	/**
	 * A write that updates a row inserts nothing; a zero TTL never expires and a long one is held to eight hours.
	 *
	 * @return void
	 */
	public function testAnUpdateIsEnoughAndTheTtlIsClamped(): void {
		$this->affected['update'] = 1;
		$slot = new SchemaCacheSlot(schemaId: 6, cacheKey: 'k');
		$this->table->write($slot, 'v', 0);
		$this->table->write($slot, 'v', 999999);

		$this->assertSame(['update', 'update'], array_column($this->statements, 'kind'));
		$this->assertNull($this->statements[0]['set']['expires']);
		$set = $this->statements[1]['set'];
		$this->assertSame(SchemaCacheTable::MAX_TTL, $set['expires']->getTimestamp() - $set['updated']->getTimestamp());
	}

	/**
	 * Deleting expired rows returns how many went.
	 *
	 * @return void
	 */
	public function testDeleteExpiredReturnsTheCount(): void {
		$this->assertSame(3, $this->table->deleteExpired());
		$this->assertSame(['delete'], array_column($this->statements, 'kind'));
	}

	/**
	 * The count is the row the select fetches.
	 *
	 * @return void
	 */
	public function testCountReturnsTheFetchedRow(): void {
		$this->fetched = ['total_entries' => 7, 'entries_with_ttl' => 2];

		$this->assertSame(['total_entries' => 7, 'entries_with_ttl' => 2], $this->table->count());
		$this->assertSame(['select'], array_column($this->statements, 'kind'));
	}

	/**
	 * A query builder that records what is built on it.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function recordingBuilder(): IQueryBuilder {
		$index = count($this->statements);
		$this->statements[$index] = ['kind' => null, 'set' => [], 'values' => [], 'eq' => []];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function (string $column, mixed $value) use ($index): string {
				$this->statements[$index]['eq'][] = $value;
				return $column;
			}
		);

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnCallback(fn () => $this->fetched);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($this->createMock(IFunctionBuilder::class));
		$qb->method('createNamedParameter')->willReturnArgument(0);
		foreach (['select', 'update', 'insert', 'delete'] as $kind) {
			$qb->method($kind)->willReturnCallback(
				function () use ($index, $kind, $qb) {
					$this->statements[$index]['kind'] = $kind;
					return $qb;
				}
			);
		}

		foreach (['from', 'where', 'andWhere', 'addSelect'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('set')->willReturnCallback(
			function (string $column, mixed $value) use ($index, $qb) {
				$this->statements[$index]['set'][$column] = $value;
				return $qb;
			}
		);
		$qb->method('values')->willReturnCallback(
			function (array $values) use ($index, $qb) {
				$this->statements[$index]['values'] = $values;
				return $qb;
			}
		);
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturnCallback(fn () => $this->affected[$this->statements[$index]['kind']]);

		return $qb;
	}
}
