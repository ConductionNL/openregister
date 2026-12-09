<?php

/**
 * Unit tests for ScheduledFilterEvaluator.
 *
 * Covers Phase 1 of notification-engine-scheduled-conditions:
 *   - scalar back-compat;
 *   - each operator happy + negative paths (equals, notEquals, withinNext, olderThan);
 *   - window boundaries (exactly now, exactly now+duration);
 *   - date-only vs date-time values;
 *   - missing fields;
 *   - unparsable values fail closed;
 *   - AND combinations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ScheduledFilterEvaluatorTest extends TestCase {

	private ScheduledFilterEvaluator $evaluator;

	private DateTimeImmutable $now;

	protected function setUp(): void {
		$this->evaluator = new ScheduledFilterEvaluator(logger: new NullLogger());
		$this->now = new DateTimeImmutable('2026-06-11T12:00:00+00:00');
	}

	public function testEmptyFilterMatches(): void {
		$this->assertTrue($this->evaluator->matchesTarget(filter: [], target: new ScheduledFilterTarget(objectData: ['status' => 'open'], now: $this->now)));
	}

	public function testScalarEqualityMatches(): void {
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['status' => 'open'], target: new ScheduledFilterTarget(objectData: ['status' => 'open'], now: $this->now))
		);

		// Type-aware (#12241): an undeclared field takes the filter value's type, so '1' reads 1 as text.
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['count' => '1'], target: new ScheduledFilterTarget(objectData: ['count' => 1], now: $this->now))
		);
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['count' => '2'], target: new ScheduledFilterTarget(objectData: ['count' => 1], now: $this->now))
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, string>, 3: bool}>
	 */
	public static function typeAwareCases(): array {
		$nullFilter = ['agendaItem' => ['operator' => 'equals', 'value' => null]];
		$string = ['agendaItem' => 'string'];
		return [
			'string equals null matches a missing field' => [$nullFilter, [], $string, true],
			'string equals null matches an empty string' => [$nullFilter, ['agendaItem' => ''], $string, true],
			'string equals null skips a set field' => [$nullFilter, ['agendaItem' => 'ai-1'], $string, false],
			'string notEquals null selects a set field' => [['agendaItem' => ['operator' => 'notEquals', 'value' => null]], ['agendaItem' => 'ai-1'], $string, true],
			'string notEquals null skips an empty string' => [['agendaItem' => ['operator' => 'notEquals', 'value' => null]], ['agendaItem' => ''], $string, false],
			'integer equals numeric text' => [['count' => ['operator' => 'equals', 'value' => 3]], ['count' => '3'], ['count' => 'integer'], true],
			'number compares numerically' => [['amount' => 2.5], ['amount' => '2.50'], ['amount' => 'number'], true],
			'declared integer with text filter value' => [['count' => '3'], ['count' => 3], ['count' => 'integer'], true],
			'boolean true matches "1"' => [['isOverdue' => true], ['isOverdue' => '1'], ['isOverdue' => 'boolean'], true],
			'boolean true matches "true" undeclared' => [['isOverdue' => true], ['isOverdue' => 'true'], [], true],
			'boolean true skips false' => [['isOverdue' => true], ['isOverdue' => false], [], false],
			'boolean true skips a missing field' => [['isOverdue' => true], [], [], false],
			'in reads the declared type' => [['count' => ['operator' => 'in', 'values' => [1, 2]]], ['count' => '2'], ['count' => 'integer'], true],
			'notIn [""] skips a missing string field' => [['agendaItem' => ['operator' => 'notIn', 'values' => ['']]], ['agendaItem' => ''], $string, false],
			'in over a list field is type-aware' => [['tags' => ['operator' => 'in', 'values' => ['7']]], ['tags' => [7, 8]], [], true],
			'equals a list stays strict' => [['tags' => ['operator' => 'equals', 'value' => 'a']], ['tags' => ['a']], [], false],
		];
	}

	/**
	 * @param array<string, mixed>  $filter The filter.
	 * @param array<string, mixed>  $data   The object data.
	 * @param array<string, string> $types  Declared types.
	 * @param bool                  $expect Whether the object matches.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('typeAwareCases')]
	public function testEqualityAndMembershipAreTypeAware(array $filter, array $data, array $types, bool $expect): void {
		$target = new ScheduledFilterTarget(objectData: $data, now: $this->now, types: $types);
		$this->assertSame($expect, $this->evaluator->matchesTarget(filter: $filter, target: $target));
	}

	public function testScalarEqualityFailsOnMismatch(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['status' => 'open'], target: new ScheduledFilterTarget(objectData: ['status' => 'done'], now: $this->now))
		);
	}

	public function testScalarEqualityFailsOnMissingField(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['status' => 'open'], target: new ScheduledFilterTarget(objectData: [], now: $this->now))
		);
	}

	public function testEqualsOperatorHappy(): void {
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'equals', 'value' => 'open']], target: new ScheduledFilterTarget(objectData: ['status' => 'open'], now: $this->now))
		);
	}

	public function testEqualsOperatorNegative(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'equals', 'value' => 'open']], target: new ScheduledFilterTarget(objectData: ['status' => 'done'], now: $this->now))
		);
	}

	public function testNotEqualsOperatorHappy(): void {
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'notEquals', 'value' => 'done']], target: new ScheduledFilterTarget(objectData: ['status' => 'open'], now: $this->now))
		);
	}

	public function testNotEqualsOperatorNegative(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'notEquals', 'value' => 'done']], target: new ScheduledFilterTarget(objectData: ['status' => 'done'], now: $this->now))
		);
	}

	public function testNotEqualsTreatsMissingFieldAsNotEqualToNonNull(): void {
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'notEquals', 'value' => 'done']], target: new ScheduledFilterTarget(objectData: [], now: $this->now))
		);
	}

	public function testNotEqualsTreatsExplicitNullVsNullAsEqual(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'notEquals', 'value' => null]], target: new ScheduledFilterTarget(objectData: ['status' => null], now: $this->now))
		);
	}

	public function testWithinNextHappy(): void {
		// dueDate 12 hours from now, window is next 24h.
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-12T00:00:00+00:00'], now: $this->now))
		);
	}

	public function testWithinNextRejectsPast(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-10T00:00:00+00:00'], now: $this->now))
		);
	}

	public function testWithinNextRejectsBeyondWindow(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-13T00:00:00+00:00'], now: $this->now))
		);
	}

	public function testWithinNextLowerBoundExactlyNowIsExcluded(): void {
		// Field date == now → strictly greater-than fails (half-open lower bound).
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-11T12:00:00+00:00'], now: $this->now))
		);
	}

	public function testWithinNextUpperBoundExactlyAtIsIncluded(): void {
		// Field date == now + 24h → inclusive upper bound matches.
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-12T12:00:00+00:00'], now: $this->now))
		);
	}

	public function testWithinNextAcceptsDateOnlyValue(): void {
		// Date-only at midnight tomorrow is 12 hours from "now" (12:00 today).
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-12'], now: $this->now))
		);
	}

	public function testOlderThanHappy(): void {
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: ['createdAt' => ['operator' => 'olderThan', 'value' => 'P30D']], target: new ScheduledFilterTarget(objectData: ['createdAt' => '2026-05-01T00:00:00+00:00'], now: $this->now))
		);
	}

	public function testOlderThanRejectsRecent(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['createdAt' => ['operator' => 'olderThan', 'value' => 'P30D']], target: new ScheduledFilterTarget(objectData: ['createdAt' => '2026-06-10T00:00:00+00:00'], now: $this->now))
		);
	}

	public function testOlderThanRejectsExactlyAtThreshold(): void {
		// 30 days before now = 2026-05-12T12:00 — strict less-than means equal is OUT.
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['createdAt' => ['operator' => 'olderThan', 'value' => 'P30D']], target: new ScheduledFilterTarget(objectData: ['createdAt' => '2026-05-12T12:00:00+00:00'], now: $this->now))
		);
	}

	public function testWithinNextFailsClosedOnMissingField(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: [], now: $this->now))
		);
	}

	public function testWithinNextFailsClosedOnUnparsableDate(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H']], target: new ScheduledFilterTarget(objectData: ['dueDate' => 'not-a-date'], now: $this->now))
		);
	}

	public function testWithinNextFailsClosedOnUnparsableDuration(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['dueDate' => ['operator' => 'withinNext', 'value' => '24h']], target: new ScheduledFilterTarget(objectData: ['dueDate' => '2026-06-12T00:00:00+00:00'], now: $this->now))
		);
	}

	public function testUnknownOperatorFailsClosed(): void {
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: ['status' => ['operator' => 'maybe', 'value' => 'open']], target: new ScheduledFilterTarget(objectData: ['status' => 'open'], now: $this->now))
		);
	}

	public function testAndCombination(): void {
		// Both entries pass.
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: [
					'status' => ['operator' => 'notEquals', 'value' => 'done'],
					'dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H'],
				], target: new ScheduledFilterTarget(objectData: [
					'status' => 'open',
					'dueDate' => '2026-06-12T00:00:00+00:00',
				], now: $this->now))
		);

		// Second entry fails → whole filter fails.
		$this->assertFalse(
			$this->evaluator->matchesTarget(filter: [
					'status' => ['operator' => 'notEquals', 'value' => 'done'],
					'dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H'],
				], target: new ScheduledFilterTarget(objectData: [
					'status' => 'open',
					'dueDate' => '2026-06-15T00:00:00+00:00',
				], now: $this->now))
		);
	}

	public function testMixedScalarAndOperatorEntries(): void {
		$this->assertTrue(
			$this->evaluator->matchesTarget(filter: [
					'priority' => 'high',
					'dueDate' => ['operator' => 'withinNext', 'value' => 'PT24H'],
				], target: new ScheduledFilterTarget(objectData: [
					'priority' => 'high',
					'dueDate' => '2026-06-12T00:00:00+00:00',
				], now: $this->now))
		);
	}

	// ---- notification-scheduled-filter-grammar: membership, instants, combinators ----

	public function testBareListMeansMembership(): void {
		// decidesk's 18 rappel rules are written this way.
		$filter = ['lifecycle' => ['open', 'in-uitvoering']];

		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['lifecycle' => 'open'], now: $this->now)));
		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['lifecycle' => 'in-uitvoering'], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['lifecycle' => 'afgedaan'], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: [], now: $this->now)));
	}

	public function testNotInIsSatisfiedByAMissingField(): void {
		$filter = ['state' => ['operator' => 'notIn', 'values' => ['paid']]];

		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: [], now: $this->now)));
		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['state' => 'open'], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['state' => 'paid'], now: $this->now)));
	}

	public function testMembershipOverAnArrayFieldIsIntersection(): void {
		$filter = ['tags' => ['b', 'c']];

		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['tags' => ['a', 'b']], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['tags' => ['a']], now: $this->now)));
	}

	public function testBeforeAndAfterResolveTheThreeInstantSpellings(): void {
		$past = ['d' => '2026-06-01T00:00:00+00:00'];

		self::assertTrue($this->evaluator->matchesTarget(filter: ['d' => ['operator' => 'before', 'value' => 'now']], target: new ScheduledFilterTarget(objectData: $past, now: $this->now)));
		self::assertTrue($this->evaluator->matchesTarget(filter: ['d' => ['operator' => 'before', 'value' => '2026-07-01']], target: new ScheduledFilterTarget(objectData: $past, now: $this->now)));
		// Signed duration: "-P7D" is a week ago, so a June date is before it.
		self::assertTrue($this->evaluator->matchesTarget(filter: ['d' => ['operator' => 'before', 'value' => '-P7D']], target: new ScheduledFilterTarget(objectData: $past, now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: ['d' => ['operator' => 'after', 'value' => 'now']], target: new ScheduledFilterTarget(objectData: $past, now: $this->now)));
	}

	public function testShillinqCombinatorEvaluates(): void {
		// APTransaction.overdue, verbatim.
		$filter = [
			'all' => [
				['field' => 'state', 'operator' => 'notIn', 'values' => ['paid', 'written-off', 'voided']],
				['field' => 'dueDate', 'operator' => 'before', 'value' => 'now'],
			],
		];

		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['state' => 'open', 'dueDate' => '2026-06-01T00:00:00+00:00'], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['state' => 'paid', 'dueDate' => '2026-06-01T00:00:00+00:00'], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['state' => 'open', 'dueDate' => '2027-01-01T00:00:00+00:00'], now: $this->now)));
	}

	public function testEmptyAllMatchesButEmptyAnyDoesNot(): void {
		// "any of nothing" is false; treating it as true would silently widen a
		// rule to the whole table.
		self::assertTrue($this->evaluator->matchesTarget(filter: ['all' => []], target: new ScheduledFilterTarget(objectData: ['x' => 1], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: ['any' => []], target: new ScheduledFilterTarget(objectData: ['x' => 1], now: $this->now)));
	}

	public function testAnyIsADisjunction(): void {
		$filter = [
			'any' => [
				['field' => 'a', 'operator' => 'equals', 'value' => 1],
				['field' => 'b', 'operator' => 'equals', 'value' => 2],
			],
		];

		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['a' => 1, 'b' => 9], now: $this->now)));
		self::assertTrue($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['a' => 9, 'b' => 2], now: $this->now)));
		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['a' => 9, 'b' => 9], now: $this->now)));
	}

	public function testAnUnexecutableFilterMatchesNothing(): void {
		// openconnector's `op` spelling. Previously accepted and silently
		// non-matching; now explicitly non-matching, and loud about it.
		$filter = ['isEnabled' => ['op' => 'equals', 'value' => true]];

		self::assertFalse($this->evaluator->matchesTarget(filter: $filter, target: new ScheduledFilterTarget(objectData: ['isEnabled' => true], now: $this->now)));
	}

}//end class
