<?php

/**
 * Direct tests for SubjectEntityIndex::discover(): detected GDPR entities grouped per object (uuid first, id as
 * fallback), the search value escaped and wrapped only in ilike mode, the type filter only when one is given, and
 * a failing lookup answering nothing with a warning that names neither the subject nor the driver message.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Gdpr\Subject\SubjectEntityIndex;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Subject\SubjectEntityIndex::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\SubjectQuery::class)]
final class SubjectEntityIndexDiscoverTest extends TestCase {

	/**
	 * Named parameter values the query was given, in order.
	 *
	 * @var array<int, mixed>
	 */
	private array $parameters = [];

	/**
	 * Hits on the same object uuid are grouped once; a hit without uuid groups by id; a hit with neither is dropped.
	 *
	 * @return void
	 */
	public function testHitsAreGroupedPerObjectWithIdFallbackAndOrphansDropped(): void {
		$rows = [
			[
				'id' => 1, 'type' => 'email', 'value' => 'a@b.nl', 'category' => 'contact', 'detected_at' => '2026-12-01',
				'object_id' => '7', 'object_uuid' => 'obj-a',
			],
			[
				'id' => 2, 'type' => 'bsn', 'value' => '999990019', 'category' => 'identifier', 'detected_at' => '2026-12-02',
				'object_id' => '7', 'object_uuid' => 'obj-a',
			],
			['id' => 3, 'type' => 'email', 'value' => 'a@b.nl', 'object_id' => '9', 'object_uuid' => ''],
			['id' => 4, 'type' => 'email', 'value' => 'a@b.nl', 'object_id' => '0', 'object_uuid' => null],
		];

		$found = $this->index($rows)->discover(new SubjectQuery(subjectId: 'a@b.nl'));

		$this->assertSame(['uuid:obj-a', 'id:9'], array_keys($found));
		$this->assertSame(7, $found['uuid:obj-a']['object_id']);
		$this->assertSame('obj-a', $found['uuid:obj-a']['object_uuid']);
		$this->assertSame(
			[
				['type' => 'email', 'value' => 'a@b.nl', 'category' => 'contact', 'detectedAt' => '2026-12-01'],
				['type' => 'bsn', 'value' => '999990019', 'category' => 'identifier', 'detectedAt' => '2026-12-02'],
			],
			$found['uuid:obj-a']['gdprEntities']
		);
		$this->assertSame(9, $found['id:9']['object_id']);
		$this->assertSame('', $found['id:9']['object_uuid']);
		$this->assertSame([['type' => 'email', 'value' => 'a@b.nl', 'category' => '', 'detectedAt' => '']], $found['id:9']['gdprEntities']);
	}

	/**
	 * Exact mode matches the escaped subject as is, and an empty type adds no type filter.
	 *
	 * @return void
	 */
	public function testExactModeUsesTheEscapedSubjectAndNoTypeFilterForAnEmptyType(): void {
		$this->index([])->discover(new SubjectQuery(subjectId: '50%_off', type: ''));

		$this->assertSame(['<50%_off>'], $this->parameters);
	}

	/**
	 * Ilike mode wraps the escaped subject in wildcards, and a type adds its own filter.
	 *
	 * @return void
	 */
	public function testIlikeModeWrapsTheEscapedSubjectAndATypeIsFiltered(): void {
		$this->index([])->discover(new SubjectQuery(subjectId: 'jan', type: 'name', mode: 'ilike'));

		$this->assertSame(['%<jan>%', 'name'], $this->parameters);
	}

	/**
	 * A failing lookup answers no groups and logs a warning with the type and the exception class only.
	 *
	 * @return void
	 */
	public function testAFailingLookupAnswersNothingAndLogsNoPersonalData(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				'[DSR] GdprEntity lookup failed',
				['type' => 'email', 'error' => RuntimeException::class]
			);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('SQLSTATE near a@b.nl'));

		$found = (new SubjectEntityIndex($db, $logger))->discover(new SubjectQuery(subjectId: 'a@b.nl', type: 'email'));

		$this->assertSame([], $found);
	}

	/**
	 * The index over a query builder that answers the given rows and records its named parameters.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows the query answers.
	 *
	 * @return SubjectEntityIndex
	 */
	private function index(array $rows): SubjectEntityIndex {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->expects($this->once())->method('closeCursor');

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq');
		$expr->method('isNotNull')->willReturn('notnull');
		$expr->method('iLike')->willReturn('ilike');

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['selectDistinct', 'from', 'innerJoin', 'where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): string {
				$this->parameters[] = $value;
				return ':p' . count($this->parameters);
			}
		);
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('escapeLikeParameter')->willReturnCallback(fn (string $s): string => '<' . $s . '>');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		return new SubjectEntityIndex($db, $logger);
	}
}
