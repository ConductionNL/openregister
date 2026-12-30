<?php

/**
 * Tests for AuditTrailIdRange: the id range of a set of objects' audit-trail rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditTrailIdRange;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuditTrailIdRange::class)]
final class AuditTrailIdRangeTest extends TestCase {

	/**
	 * The uuid lists the queries named, one per query.
	 *
	 * @var list<list<string>>
	 */
	private array $asked = [];

	/**
	 * A range reader whose queries answer the given rows in turn.
	 *
	 * @param list<array{first_id: int|string|null, last_id: int|string|null}|false> $answers One row per query.
	 *
	 * @return AuditTrailIdRange
	 */
	private function range(array $answers): AuditTrailIdRange {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function () use (&$answers): IQueryBuilder {
			$qb = $this->createMock(originalClassName: IQueryBuilder::class);
			$functions = $this->createMock(originalClassName: IFunctionBuilder::class);
			$functions->method('min')->willReturn($this->createMock(originalClassName: IQueryFunction::class));
			$functions->method('max')->willReturn($this->createMock(originalClassName: IQueryFunction::class));
			$qb->method('func')->willReturn($functions);
			$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
			$expr->method('in')->willReturn('object_uuid IN (:uuids)');
			$qb->method('expr')->willReturn($expr);
			$qb->method('createNamedParameter')->willReturnCallback(function (mixed $value): string {
				$this->asked[] = $value;
				return ':uuids';
			});
			$qb->method('selectAlias')->willReturnSelf();
			$qb->method('from')->willReturnSelf();
			$qb->method('where')->willReturnSelf();
			$result = $this->createMock(originalClassName: IResult::class);
			$result->method('fetch')->willReturn(array_shift($answers));
			$qb->method('executeQuery')->willReturn($result);
			return $qb;
		});

		return new AuditTrailIdRange(db: $db);
	}//end range()

	public function testTheRangeRunsFromTheFirstToTheLastRowOfTheObjects(): void {
		$range = $this->range(answers: [['first_id' => '10', 'last_id' => '40']])->of(['a', 'b', 'a']);

		$this->assertSame(expected: ['from' => 10, 'to' => 40], actual: $range);
		$this->assertSame(expected: [['a', 'b']], actual: $this->asked, message: 'each object is named once');
	}//end testTheRangeRunsFromTheFirstToTheLastRowOfTheObjects()

	public function testObjectsWithoutRowsHaveNoRange(): void {
		$this->assertNull(actual: $this->range(answers: [['first_id' => null, 'last_id' => null]])->of(['a']));
	}//end testObjectsWithoutRowsHaveNoRange()

	public function testNoObjectsAskNothing(): void {
		$this->assertNull(actual: $this->range(answers: [])->of([]));
		$this->assertSame(expected: [], actual: $this->asked);
	}//end testNoObjectsAskNothing()

	public function testManyObjectsAreAskedInChunksAndTheRangesJoined(): void {
		$uuids = array_map(static fn (int $i): string => 'u' . $i, range(1, AuditTrailIdRange::CHUNK + 5));
		$range = $this->range(answers: [['first_id' => 50, 'last_id' => 90], ['first_id' => 20, 'last_id' => 60]])->of($uuids);

		$this->assertSame(expected: ['from' => 20, 'to' => 90], actual: $range);
		$this->assertCount(expectedCount: 2, haystack: $this->asked);
		$this->assertCount(expectedCount: AuditTrailIdRange::CHUNK, haystack: $this->asked[0]);
		$this->assertCount(expectedCount: 5, haystack: $this->asked[1]);
	}//end testManyObjectsAreAskedInChunksAndTheRangesJoined()

	public function testAChunkWithoutRowsLeavesTheOtherChunksRange(): void {
		$uuids = array_map(static fn (int $i): string => 'u' . $i, range(1, AuditTrailIdRange::CHUNK + 1));
		$range = $this->range(answers: [['first_id' => null, 'last_id' => null], ['first_id' => 7, 'last_id' => 7]])->of($uuids);

		$this->assertSame(expected: ['from' => 7, 'to' => 7], actual: $range);
	}//end testAChunkWithoutRowsLeavesTheOtherChunksRange()
}//end class
