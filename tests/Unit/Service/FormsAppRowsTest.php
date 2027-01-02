<?php

/**
 * FormsAppRows: the status a form shows and the submissions it has, read from the Forms app tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\FormsAppRows;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/generic-integrations/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\FormsAppRows::class)]
class FormsAppRowsTest extends TestCase {

	public static function statuses(): array {
		return [
			'archived wins over an expiry'  => [1, 1, 'archived'],
			'draft wins over an expiry'     => [2, 1, 'draft'],
			'expired form is closed'        => [0, 1, 'closed'],
			'no expiry stays open'          => [0, 0, 'open'],
			'future expiry stays open'      => [0, PHP_INT_MAX, 'open'],
		];
	}

	#[DataProvider('statuses')]
	public function testTheStatusFollowsTheStateAndTheExpiry(int $state, int $expires, string $expected): void {
		$rows = new FormsAppRows(db: $this->createMock(type: IDBConnection::class));

		$this->assertSame(expected: $expected, actual: $rows->status($state, $expires));
	}

	public function testSubmissionCountReadsTheCount(): void {
		$result = $this->createMock(type: IResult::class);
		$result->method('fetchOne')->willReturn('7');
		$result->expects($this->once())->method('closeCursor');
		$expr = $this->createMock(type: IExpressionBuilder::class);
		$query = $this->createMock(type: IQueryBuilder::class);
		$query->method('createFunction')->willReturn('COUNT(*)');
		$query->method('select')->willReturnSelf();
		$query->method('from')->with('forms_v2_submissions')->willReturnSelf();
		$query->method('where')->willReturnSelf();
		$query->method('expr')->willReturn($expr);
		$query->method('executeQuery')->willReturn($result);
		$db = $this->createMock(type: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);

		$this->assertSame(expected: 7, actual: (new FormsAppRows(db: $db))->submissionCount(3));
	}

	public function testSubmissionCountIsZeroWhenTheFormsTableIsMissing(): void {
		$db = $this->createMock(type: IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('no such table'));

		$this->assertSame(expected: 0, actual: (new FormsAppRows(db: $db))->submissionCount(3));
	}
}
