<?php

/**
 * Unit tests for FormsAppRows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\FormsAppRows;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The canonical status of an NC Forms form and its defensive submission count.
 */
#[CoversClass(FormsAppRows::class)]
class FormsAppRowsTest extends TestCase {

	/**
	 * Cases of NC Forms state and expiry with the status they map to.
	 *
	 * @return array<string, array{int, int, string}>
	 */
	public static function statusCases(): array {
		return [
			'active without expiry'  => [0, 0, 'open'],
			'archived'               => [1, 0, 'archived'],
			'draft'                  => [2, 0, 'draft'],
			'active, expired'        => [0, (time() - 3600), 'closed'],
			'active, expires later'  => [0, (time() + 3600), 'open'],
			'archived beats expiry'  => [1, (time() - 3600), 'archived'],
			'draft beats expiry'     => [2, (time() - 3600), 'draft'],
		];
	}//end statusCases()

	/**
	 * The numeric state and expiry map onto the canonical status string.
	 *
	 * @param int    $state    The NC Forms state.
	 * @param int    $expires  The expiry epoch.
	 * @param string $expected The canonical status.
	 *
	 * @return void
	 */
	#[DataProvider('statusCases')]
	public function testStatusMapsStateAndExpiry(int $state, int $expires, string $expected): void {
		$rows = new FormsAppRows(db: $this->createMock(originalClassName: IDBConnection::class));

		$this->assertSame(expected: $expected, actual: $rows->status(state: $state, expires: $expires));
	}//end testStatusMapsStateAndExpiry()

	/**
	 * The submission count is the number the COUNT query returns.
	 *
	 * @return void
	 */
	public function testSubmissionCountReturnsTheCountedRows(): void {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchOne')->willReturn('4');
		$result->expects($this->once())->method('closeCursor');

		$rows = new FormsAppRows(db: $this->dbReturning(result: $result));

		$this->assertSame(expected: 4, actual: $rows->submissionCount(formId: 12));
	}//end testSubmissionCountReturnsTheCountedRows()

	/**
	 * A failing query counts as no submissions instead of an error.
	 *
	 * @return void
	 */
	public function testSubmissionCountIsZeroWhenTheQueryFails(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('no such table'));

		$this->assertSame(expected: 0, actual: (new FormsAppRows(db: $db))->submissionCount(formId: 12));
	}//end testSubmissionCountIsZeroWhenTheQueryFails()

	/**
	 * A connection whose query builder answers with the given result.
	 *
	 * @param IResult $result The result the query executes to.
	 *
	 * @return IDBConnection The connection.
	 */
	private function dbReturning(IResult $result): IDBConnection {
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('createFunction')->willReturn('COUNT(*)');
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturn(':formId');
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}//end dbReturning()
}//end class
