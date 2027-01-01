<?php

/**
 * Tests for DestructionQuery: which destruction entries of the audit trail a sync read asks for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Value\DestructionQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DestructionQuery::class)]
final class DestructionQueryTest extends TestCase {

	/**
	 * The query reads the audit action that records a destruction.
	 *
	 * @return void
	 */
	public function testItReadsTheDestroyedAction(): void {
		$this->assertSame('object.destroyed', DestructionQuery::DESTRUCTION_ACTION);
	}//end testItReadsTheDestroyedAction()

	/**
	 * Without filters the query reads every register, schema and actor, unpaged, from the start.
	 *
	 * @return void
	 */
	public function testWithoutFiltersItReadsEverythingFromTheStart(): void {
		$since = new DateTimeImmutable('2026-12-01T00:00:00+00:00');

		$query = new DestructionQuery(since: $since);

		$this->assertSame($since, $query->since);
		$this->assertSame([null, null, null, null, 0], [$query->registerId, $query->schemaId, $query->actor, $query->limit, $query->offset]);
	}//end testWithoutFiltersItReadsEverythingFromTheStart()

	/**
	 * Another page keeps every filter and changes only the limit and offset.
	 *
	 * @return void
	 */
	public function testAnotherPageKeepsTheFiltersAndMovesOnlyThePage(): void {
		$since = new DateTimeImmutable('2026-12-01T00:00:00+00:00');
		$query = new DestructionQuery(since: $since, registerId: 3, schemaId: 7, actor: 'alice', limit: 10, offset: 0);

		$next = $query->page(limit: 10, offset: 10);

		$this->assertNotSame($query, $next);
		$this->assertSame($since, $next->since);
		$this->assertSame([3, 7, 'alice', 10, 10], [$next->registerId, $next->schemaId, $next->actor, $next->limit, $next->offset]);
		$this->assertSame([10, 0], [$query->limit, $query->offset], 'the original query is unchanged');
	}//end testAnotherPageKeepsTheFiltersAndMovesOnlyThePage()

	/**
	 * A page without a limit reads every remaining row.
	 *
	 * @return void
	 */
	public function testAPageWithoutALimitReadsTheRest(): void {
		$next = (new DestructionQuery(since: new DateTimeImmutable(), limit: 5))->page(limit: null, offset: 20);

		$this->assertNull($next->limit);
		$this->assertSame(20, $next->offset);
	}//end testAPageWithoutALimitReadsTheRest()
}//end class
