<?php

declare(strict_types=1);

/**
 * Unit tests for the entity-relation query helpers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\EntityRelation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db\EntityRelation;

use OCA\OpenRegister\Db\EntityRelation\EntityRelationQueries;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Fetching rows closes the cursor; a mention gives four integer conditions in a fixed order.
 *
 * @covers \OCA\OpenRegister\Db\EntityRelation\EntityRelationQueries
 */
class EntityRelationQueriesTest extends TestCase
{
	/**
	 * A query builder whose executeQuery() returns the given result.
	 *
	 * @param IResult $result The result.
	 *
	 * @return IQueryBuilder
	 */
	private function queryReturning(IResult $result): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->once())->method('executeQuery')->willReturn($result);
		return $qb;
	}//end queryReturning()

	/**
	 * All rows come back as fetched and the cursor is closed.
	 *
	 * @return void
	 */
	public function testAllRowsReturnsEveryRowAndClosesTheCursor(): void {
		$rows   = [['id' => 1], ['id' => 2]];
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->expects($this->once())->method('closeCursor');

		$this->assertSame($rows, (new EntityRelationQueries())->allRows(qb: $this->queryReturning(result: $result)));
	}//end testAllRowsReturnsEveryRowAndClosesTheCursor()

	/**
	 * One fetched row means true; no row (false) means false; the cursor is closed both times.
	 *
	 * @return void
	 */
	public function testAnyRowIsTrueOnlyWhenARowIsFetched(): void {
		$found = $this->createMock(IResult::class);
		$found->method('fetch')->willReturn(['id' => 7]);
		$found->expects($this->once())->method('closeCursor');

		$none = $this->createMock(IResult::class);
		$none->method('fetch')->willReturn(false);
		$none->expects($this->once())->method('closeCursor');

		$queries = new EntityRelationQueries();
		$this->assertTrue($queries->anyRow(qb: $this->queryReturning(result: $found)));
		$this->assertFalse($queries->anyRow(qb: $this->queryReturning(result: $none)));
	}//end testAnyRowIsTrueOnlyWhenARowIsFetched()

	/**
	 * The conditions are entity, chunk, start and end, each bound as an integer parameter.
	 *
	 * @return void
	 */
	public function testMentionConditionsAreEntityChunkStartAndEnd(): void {
		$bound = [];
		$qb    = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value, $type) use (&$bound): string {
				$bound[] = [$value, $type];
				return ':p'.count($bound);
			}
		);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(fn (string $column, string $param): string => $column.'='.$param);
		$qb->method('expr')->willReturn($expr);

		$conditions = (new EntityRelationQueries())->mentionConditions(
			qb: $qb,
			mention: new EntityMention(entityId: 11, chunkId: 22, positionStart: 33, positionEnd: 44)
		);

		$this->assertSame(['entity_id=:p1', 'chunk_id=:p2', 'position_start=:p3', 'position_end=:p4'], $conditions);
		$this->assertSame(
			[[11, IQueryBuilder::PARAM_INT], [22, IQueryBuilder::PARAM_INT], [33, IQueryBuilder::PARAM_INT], [44, IQueryBuilder::PARAM_INT]],
			$bound
		);
	}//end testMentionConditionsAreEntityChunkStartAndEnd()
}//end class
