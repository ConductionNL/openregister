<?php

/**
 * IdCursorTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\IdCursor;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An id cursor reads the rows after the last id it has seen, with the id bound as an integer parameter.
 */
#[CoversClass(\OCA\OpenRegister\Db\IdCursor::class)]
class IdCursorTest extends TestCase {

	public function testItSelectsTheRowsAfterItsIdAsAnIntegerParameter(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->expects($this->once())->method('gt')->with('id', ':after')->willReturn('id > :after');

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('createNamedParameter')->with(1200, IQueryBuilder::PARAM_INT)->willReturn(':after');

		$cursor = new IdCursor(afterId: 1200, limit: 100);

		$this->assertSame('id > :after', $cursor->after(qb: $qb));
		$this->assertSame(100, $cursor->limit);
		$this->assertSame(1200, $cursor->afterId);
	}//end testItSelectsTheRowsAfterItsIdAsAnIntegerParameter()
}//end class
