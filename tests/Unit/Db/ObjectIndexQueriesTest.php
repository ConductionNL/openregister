<?php

/**
 * ObjectIndexQueries: the object index's shared query clauses and row read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexQueries;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectIndexQueries::class)]
final class ObjectIndexQueriesTest extends TestCase {

	/** @var IQueryBuilder&MockObject */
	private IQueryBuilder $qb;

	/** @var IExpressionBuilder&MockObject */
	private IExpressionBuilder $expr;

	/**
	 * A query builder whose expressions render as text and whose parameters echo their value.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->expr = $this->createMock(IExpressionBuilder::class);
		$this->expr->method('isNull')->willReturnCallback(static fn (string $column): string => $column . ' IS NULL');
		$this->expr->method('eq')->willReturnCallback(static fn (string $column, mixed $value): string => $column . ' = ' . $value);
		$this->expr->method('in')->willReturnCallback(static fn (string $column, mixed $value): string => $column . ' IN ' . $value);
		$this->qb = $this->createMock(IQueryBuilder::class);
		$this->qb->method('expr')->willReturn($this->expr);
		$this->qb->method('createNamedParameter')->willReturnCallback(
			static fn (mixed $value, mixed $type = null): string => json_encode($value) . ':' . (string)$type
		);
	}//end setUp()

	/**
	 * Deleted rows are left out unless asked for.
	 *
	 * @return void
	 */
	public function testLiveLeavesOutDeletedRows(): void {
		$this->qb->expects($this->once())->method('andWhere')->with('deleted_at IS NULL');

		(new ObjectIndexQueries())->live($this->qb, false);
		(new ObjectIndexQueries())->live($this->qb, true);
	}//end testLiveLeavesOutDeletedRows()

	/**
	 * A register scope filters on the register id as an integer; no scope adds nothing.
	 *
	 * @return void
	 */
	public function testRegisterScope(): void {
		$this->qb->expects($this->once())->method('andWhere')->with('register_id = 4:' . IQueryBuilder::PARAM_INT);

		(new ObjectIndexQueries())->register($this->qb, 4);
		(new ObjectIndexQueries())->register($this->qb, null);
	}//end testRegisterScope()

	/**
	 * A schema scope filters on the schema ids as integers; no scope adds nothing.
	 *
	 * @return void
	 */
	public function testSchemaScope(): void {
		$this->qb->expects($this->once())->method('andWhere')->with('schema_id IN [5,6]:' . IQueryBuilder::PARAM_INT_ARRAY);

		(new ObjectIndexQueries())->schemas($this->qb, ['5', 6]);
		(new ObjectIndexQueries())->schemas($this->qb, null);
	}//end testSchemaScope()

	/**
	 * A row's magic table is named after its register and schema ids.
	 *
	 * @return void
	 */
	public function testTheMagicTableIsNamedAfterRegisterAndSchema(): void {
		$this->assertSame('openregister_table_3_9', (new ObjectIndexQueries())->tableOf(['register_id' => '3', 'schema_id' => 9]));
	}//end testTheMagicTableIsNamedAfterRegisterAndSchema()

	/**
	 * The rows are read and the cursor closed.
	 *
	 * @return void
	 */
	public function testRowsReadsAndClosesTheCursor(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([['uuid' => 'a']]);
		$result->expects($this->once())->method('closeCursor');
		$this->qb->method('executeQuery')->willReturn($result);

		$this->assertSame([['uuid' => 'a']], (new ObjectIndexQueries())->rows($this->qb));
	}//end testRowsReadsAndClosesTheCursor()
}//end class
