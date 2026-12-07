<?php

/**
 * Direct tests of AuditTrailStatistics::totalsOfEveryPair.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditTrailStatistics;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * One grouped read over the whole table, keyed per register and schema.
 */
class AuditTrailStatisticsEveryPairDirectTest extends TestCase {

	/**
	 * The table the query was pointed at.
	 *
	 * @var string|null
	 */
	private ?string $table = null;

	/**
	 * The grouping the query asked for.
	 *
	 * @var array<int, string>
	 */
	private array $grouped = [];

	/**
	 * Whether a where clause was added.
	 *
	 * @var bool
	 */
	private bool $filtered = false;

	/**
	 * Whether the cursor was closed.
	 *
	 * @var bool
	 */
	private bool $closed = false;

	/**
	 * The statistics over the given rows, or over a read that throws.
	 *
	 * @param array<int, array<string, mixed>> $rows   The grouped rows.
	 * @param bool                             $throws Whether the read fails.
	 *
	 * @return AuditTrailStatistics The statistics.
	 */
	private function statistics(array $rows, bool $throws = false): AuditTrailStatistics {
		$cursor = 0;
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnCallback(
			function () use ($rows, &$cursor): array|false {
				if ($cursor >= count($rows)) {
					return false;
				}

				return $rows[$cursor++];
			}
		);
		$result->method('closeCursor')->willReturnCallback(
			function (): bool {
				$this->closed = true;
				return true;
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->method('from')->willReturnCallback(
			function (string $table) use ($qb): IQueryBuilder {
				$this->table = $table;
				return $qb;
			}
		);
		$qb->method('where')->willReturnCallback(
			function () use ($qb): IQueryBuilder {
				$this->filtered = true;
				return $qb;
			}
		);
		$qb->method('groupBy')->willReturnCallback(
			function (...$columns) use ($qb): IQueryBuilder {
				$this->grouped = $columns;
				return $qb;
			}
		);
		if ($throws === true) {
			$qb->method('executeQuery')->willThrowException(new RuntimeException('table gone'));
		} else {
			$qb->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new AuditTrailStatistics(db: $db, tableName: 'openregister_audit_trails');
	}//end statistics()

	/**
	 * Every pair is keyed by its stored register then schema, with integer totals.
	 *
	 * @return void
	 */
	public function testEveryPairIsKeyedByRegisterThenSchema(): void {
		$totals = $this->statistics(
			rows: [
				['register' => '3', 'schema' => '7', 'total' => '12', 'size' => '4096'],
				['register' => '3', 'schema' => '8', 'total' => '1', 'size' => '10'],
				['register' => '4', 'schema' => '7', 'total' => '2', 'size' => '0'],
			]
		)->totalsOfEveryPair();

		$this->assertSame(
			[
				'3' => [
					'7' => ['total' => 12, 'size' => 4096],
					'8' => ['total' => 1, 'size' => 10],
				],
				'4' => ['7' => ['total' => 2, 'size' => 0]],
			],
			$totals
		);
		$this->assertSame('openregister_audit_trails', $this->table);
		$this->assertSame(['register', 'schema'], $this->grouped);
		$this->assertFalse($this->filtered, 'The whole table is read, not a subset.');
		$this->assertTrue($this->closed, 'The cursor is closed after the read.');
	}//end testEveryPairIsKeyedByRegisterThenSchema()

	/**
	 * A row without a register or schema lands under the empty key.
	 *
	 * @return void
	 */
	public function testAMissingRegisterOrSchemaIsTheEmptyKey(): void {
		$totals = $this->statistics(
			rows: [
				['register' => null, 'schema' => null, 'total' => 5, 'size' => 50],
				['register' => '9', 'total' => 1, 'size' => 1],
			]
		)->totalsOfEveryPair();

		$this->assertSame(
			[
				'' => ['' => ['total' => 5, 'size' => 50]],
				'9' => ['' => ['total' => 1, 'size' => 1]],
			],
			$totals
		);
	}//end testAMissingRegisterOrSchemaIsTheEmptyKey()

	/**
	 * A missing total or size counts as zero.
	 *
	 * @return void
	 */
	public function testAMissingTotalOrSizeIsZero(): void {
		$totals = $this->statistics(rows: [['register' => '1', 'schema' => '2']])->totalsOfEveryPair();

		$this->assertSame(['1' => ['2' => ['total' => 0, 'size' => 0]]], $totals);
	}//end testAMissingTotalOrSizeIsZero()

	/**
	 * An empty table is an empty answer, not a failure.
	 *
	 * @return void
	 */
	public function testAnEmptyTableIsAnEmptyAnswer(): void {
		$this->assertSame([], $this->statistics(rows: [])->totalsOfEveryPair());
	}//end testAnEmptyTableIsAnEmptyAnswer()

	/**
	 * A failing read is null, so the caller can tell it from an empty table.
	 *
	 * @return void
	 */
	public function testAFailingReadIsNull(): void {
		$this->assertNull($this->statistics(rows: [], throws: true)->totalsOfEveryPair());
	}//end testAFailingReadIsNull()
}//end class
