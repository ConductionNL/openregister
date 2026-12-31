<?php

/**
 * Purging expired raw rows from a magic table: only this register and schema's rows past their expiry, never one that is archived, frozen, locked or under retention, and the object index resynced when anything went.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge::class)]
final class MagicExpiredRowPurgeTest extends TestCase {

	/**
	 * The table's columns.
	 *
	 * @var MagicBulkTableColumns&MockObject
	 */
	private MagicBulkTableColumns&MockObject $columns;

	/**
	 * The object index.
	 *
	 * @var ObjectIndexMapper&MockObject
	 */
	private ObjectIndexMapper&MockObject $index;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The conditions the delete was built with, in order, as readable strings.
	 *
	 * @var array<int, string>
	 */
	private array $conditions = [];

	private RegisterSchema $table;

	/**
	 * Build the doubles; the table is register 3, schema 8.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->columns = $this->createMock(MagicBulkTableColumns::class);
		$this->index = $this->createMock(ObjectIndexMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->db = $this->createMock(IDBConnection::class);

		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(8);
		$this->table = new RegisterSchema(register: $register, schema: $schema);
	}//end setUp()

	/**
	 * The purge over the doubles, with or without the object index.
	 *
	 * @param bool $withIndex Whether the object index is wired.
	 *
	 * @return MagicExpiredRowPurge
	 */
	private function purge(bool $withIndex = true): MagicExpiredRowPurge {
		return new MagicExpiredRowPurge(
			sql: new MagicTableSql(db: $this->db, config: $this->createMock(IConfig::class), logger: $this->logger),
			columns: $this->columns,
			objectIndex: ($withIndex === true ? $this->index : null)
		);
	}//end purge()

	/**
	 * A query builder that records the delete's table and conditions and deletes the given number of rows.
	 *
	 * @param int $deleted The rows the statement deletes.
	 *
	 * @return void
	 */
	private function deleting(int $deleted): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(fn (string $column, mixed $value): string => $column . ' = ' . $value);
		$expr->method('isNotNull')->willReturnCallback(fn (string $column): string => $column . ' IS NOT NULL');
		$expr->method('isNull')->willReturnCallback(fn (string $column): string => $column . ' IS NULL');
		$expr->method('lt')->willReturnCallback(fn (string $column, mixed $value): string => $column . ' < ' . $value);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(fn (mixed $value, mixed $type): string => ':' . $value);
		$qb->method('createFunction')->willReturnCallback(fn (string $call): string => $call);
		$qb->method('delete')->willReturnCallback(
			function (string $table) use ($qb): IQueryBuilder {
				$this->conditions[] = 'DELETE ' . $table;
				return $qb;
			}
		);
		$record = function (mixed $condition) use ($qb): IQueryBuilder {
			$this->conditions[] = (string)$condition;
			return $qb;
		};
		$qb->method('where')->willReturnCallback($record);
		$qb->method('andWhere')->willReturnCallback($record);
		$qb->method('executeStatement')->willReturn($deleted);

		$this->db->method('getQueryBuilder')->willReturn($qb);
	}//end deleting()

	/**
	 * Without readable columns nothing is deleted, and the skip is logged.
	 *
	 * @return void
	 */
	public function testUnreadableColumnsSkipThePurge(): void {
		$this->columns->method('of')->with('oc_or_3_8')->willReturn([]);
		$this->db->expects($this->never())->method('getQueryBuilder');
		$this->logger->expects($this->once())->method('warning')
			->with('[MagicBulkHandler] Skipped the expiry purge: the table columns could not be read', $this->callback(fn (array $context): bool => $context['table'] === 'oc_or_3_8'));

		$this->assertSame(0, $this->purge()->purge(table: $this->table, tableName: 'oc_or_3_8'));
	}//end testUnreadableColumnsSkipThePurge()

	/**
	 * Only this register and schema's rows past their expiry go, minus every row a present keeping column marks.
	 *
	 * @return void
	 */
	public function testDeletesExpiredRowsAndKeepsMarkedOnes(): void {
		$this->columns->method('of')->willReturn(['_id', '_expires', '_archived', '_locked', '_retention']);
		$this->deleting(deleted: 4);
		$this->index->expects($this->once())->method('resync')->with('oc_or_3_8');
		$this->logger->expects($this->once())->method('info')->with(
			'[MagicBulkHandler] Purged expired raw rows',
			$this->callback(fn (array $context): bool => $context['register'] === 3 && $context['schema'] === 8 && $context['table'] === 'oc_or_3_8' && $context['purged'] === 4)
		);

		$this->assertSame(4, $this->purge()->purge(table: $this->table, tableName: 'oc_or_3_8'));
		$this->assertSame(
			[
				'DELETE oc_or_3_8',
				'_register = :3',
				'_schema = :8',
				'_expires IS NOT NULL',
				'_expires < NOW()',
				'_archived IS NULL',
				'_locked IS NULL',
				'_retention IS NULL',
			],
			$this->conditions
		);
	}//end testDeletesExpiredRowsAndKeepsMarkedOnes()

	/**
	 * When nothing was deleted the object index is left alone, and the purge is still logged.
	 *
	 * @return void
	 */
	public function testNothingDeletedLeavesTheIndex(): void {
		$this->columns->method('of')->willReturn(['_frozen']);
		$this->deleting(deleted: 0);
		$this->index->expects($this->never())->method('resync');
		$this->logger->expects($this->once())->method('info');

		$this->assertSame(0, $this->purge()->purge(table: $this->table, tableName: 't'));
		$this->assertSame('_frozen IS NULL', end($this->conditions));
	}//end testNothingDeletedLeavesTheIndex()

	/**
	 * Without an object index the purge still deletes.
	 *
	 * @return void
	 */
	public function testWithoutObjectIndex(): void {
		$this->columns->method('of')->willReturn(['_id']);
		$this->deleting(deleted: 2);

		$this->assertSame(2, $this->purge(withIndex: false)->purge(table: $this->table, tableName: 't'));
		$this->assertSame('_expires < NOW()', end($this->conditions));
	}//end testWithoutObjectIndex()
}//end class
