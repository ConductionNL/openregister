<?php

/**
 * OpenRegister EntityRelationQueriesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationQueries;
use OCA\OpenRegister\Files\Db\EntityMention;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Fetching rows closes the cursor, and a mention gives four conditions in a fixed order.
 *
 * @covers \OCA\OpenRegister\Db\EntityRelationQueries
 */
class EntityRelationQueriesTest extends TestCase {

	public function testAllRowsReturnsEveryRowAndClosesTheCursor(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([['id' => 1], ['id' => 2]]);
		$result->expects($this->once())->method('closeCursor');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('executeQuery')->willReturn($result);

		$this->assertSame([['id' => 1], ['id' => 2]], (new EntityRelationQueries())->allRows(qb: $qb));
	}//end testAllRowsReturnsEveryRowAndClosesTheCursor()

	public function testAnyRowIsTrueOnlyWhenARowCame(): void {
		foreach ([[['id' => 1], true], [false, false]] as [$row, $expected]) {
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturn($row);
			$result->expects($this->once())->method('closeCursor');
			$qb = $this->createMock(IQueryBuilder::class);
			$qb->method('executeQuery')->willReturn($result);

			$this->assertSame($expected, (new EntityRelationQueries())->anyRow(qb: $qb));
		}
	}//end testAnyRowIsTrueOnlyWhenARowCame()

	public function testAMentionGivesFourConditionsInOrder(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column): string => $column);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');

		$conditions = (new EntityRelationQueries())->mentionConditions(
			qb: $qb,
			mention: new EntityMention(entityId: 7, chunkId: 3, positionStart: 10, positionEnd: 20)
		);

		$this->assertSame(['entity_id', 'chunk_id', 'position_start', 'position_end'], $conditions);
	}//end testAMentionGivesFourConditionsInOrder()
}//end class
