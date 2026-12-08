<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\MailTableQueries;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * MailTableQueries::rfcMessageIdsQuery, which no test called by name: the RFC Message-ID
 * lookup over a list of Mail message row ids.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class MailTableQueriesRfcMessageIdsDirectTest extends TestCase {

	public function testSelectsIdAndMessageIdForTheGivenRowsAsAnIntList(): void {
		$expr = $this->createMock(IExpressionBuilder::class);
		$qb   = $this->createMock(IQueryBuilder::class);
		$db   = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('getQueryBuilder')->willReturn($qb);

		$qb->expects($this->once())->method('select')->with('id', 'message_id')->willReturnSelf();
		$qb->expects($this->once())->method('from')->with('mail_messages')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('createNamedParameter')
			->with([11, 12, 13], IQueryBuilder::PARAM_INT_ARRAY)->willReturn(':ids');
		$expr->expects($this->once())->method('in')->with('id', ':ids')->willReturn('id IN (:ids)');
		$qb->expects($this->once())->method('where')->with('id IN (:ids)')->willReturnSelf();

		$this->assertSame($qb, (new MailTableQueries($db))->rfcMessageIdsQuery(['a' => 11, 'b' => 12, 'c' => 13]));
	}//end testSelectsIdAndMessageIdForTheGivenRowsAsAnIntList()
}//end class
