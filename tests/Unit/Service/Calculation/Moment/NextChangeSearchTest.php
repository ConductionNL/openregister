<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The next-change search finds the first second a temporal value differs from its value at the save.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\Moment;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\Moment\NextChange;
use OCA\OpenRegister\Service\Calculation\Moment\NextChangeSearch;
use OCA\OpenRegister\Service\Calculation\Moment\ValueOverTime;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the next-change search of design D-4.
 */
#[CoversClass(NextChangeSearch::class)]
#[CoversClass(NextChange::class)]
#[CoversClass(ValueOverTime::class)]
final class NextChangeSearchTest extends TestCase {

	/**
	 * An overdue flag saved at 10:00 with a due date the next day at 17:00 changes at 17:00 that day.
	 *
	 * @return void
	 */
	public function testAnOverdueFlagChangesAtTheDeadline(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$evaluator = new CalculationEvaluator(new PlaceholderResolver($session));

		$change = (new NextChangeSearch())->forValue(
			new ValueOverTime(
				evaluator: $evaluator,
				payload: ['dueDate' => '2027-01-05T17:00:00+00:00'],
				expression: ['gte' => [['now' => true], ['prop' => 'dueDate']]],
				from: new DateTimeImmutable('2027-01-04T10:00:00+00:00')
			)
		);

		$this->assertFalse($change->horizon);
		$this->assertSame(expected: '2027-01-05T17:00:00+00:00', actual: $change->at->format(DATE_ATOM));
	}//end testAnOverdueFlagChangesAtTheDeadline()

	/**
	 * A days-left condition saved 20 days before the deadline crosses 14 days before it, to the second.
	 *
	 * @return void
	 */
	public function testADueSoonConditionCrossesFourteenDaysBefore(): void {
		$due = new DateTimeImmutable('2027-03-01T09:30:00+00:00');

		$change = (new NextChangeSearch())->find(
			valueAt: static fn (DateTimeImmutable $at): bool => ($due->getTimestamp() - $at->getTimestamp()) <= (14 * 86400),
			from: $due->modify('-20 days')->modify('+3 hours')
		);

		$this->assertFalse($change->horizon);
		$this->assertSame(expected: '2027-02-15T09:30:00+00:00', actual: $change->at->format(DATE_ATOM));
	}//end testADueSoonConditionCrossesFourteenDaysBefore()

	/**
	 * A value that never changes arms a re-check at the horizon, 400 days ahead, flagged as such.
	 *
	 * @return void
	 */
	public function testNoChangeGivesTheHorizon(): void {
		$from  = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$calls = 0;

		$change = (new NextChangeSearch())->find(
			valueAt: static function () use (&$calls): string {
				$calls++;
				return 'green';
			},
			from: $from
		);

		$this->assertTrue($change->horizon);
		$this->assertSame(expected: $from->modify('+400 days')->getTimestamp(), actual: $change->at->getTimestamp());
		$this->assertSame(expected: NextChangeSearch::HORIZON_DAYS + 1, actual: $calls);
	}//end testNoChangeGivesTheHorizon()

	/**
	 * A change late in the horizon still takes at most about 420 evaluations.
	 *
	 * @return void
	 */
	public function testTheSearchIsBounded(): void {
		$from   = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$switch = $from->modify('+399 days')->modify('+12345 seconds')->getTimestamp();
		$calls  = 0;

		$change = (new NextChangeSearch())->find(
			valueAt: static function (DateTimeImmutable $at) use (&$calls, $switch): string {
				$calls++;
				return $at->getTimestamp() >= $switch ? 'red' : 'amber';
			},
			from: $from
		);

		$this->assertSame(expected: $switch, actual: $change->at->getTimestamp());
		$this->assertLessThanOrEqual(420, $calls);
	}//end testTheSearchIsBounded()

	/**
	 * A calculation that starts failing is a change too: the failure counts as null.
	 *
	 * @return void
	 */
	public function testAnEvaluationFailureCountsAsAChange(): void {
		$from = new DateTimeImmutable('2027-01-01T00:00:00+00:00');
		$stop = $from->modify('+2 days')->getTimestamp();

		$change = (new NextChangeSearch())->find(
			valueAt: static function (DateTimeImmutable $at) use ($stop): int {
				if ($at->getTimestamp() >= $stop) {
					throw new EvaluationException('No date.');
				}

				return 3;
			},
			from: $from
		);

		$this->assertSame(expected: $stop, actual: $change->at->getTimestamp());
		$this->assertSame(expected: 'UTC', actual: $change->at->getTimezone()->getName());
	}//end testAnEvaluationFailureCountsAsAChange()
}//end class
