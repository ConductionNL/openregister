<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of WorkingCalendarRules: rule kinds, easter offsets, fixed
 * month/day ranges, observed shifts (nested or flat, weekday names or ISO
 * numbers) and exception dates (bare or named, sorted, anchored pattern).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules::class)]
final class WorkingCalendarRulesTest extends TestCase {

	private function rules(): WorkingCalendarRules {
		return new WorkingCalendarRules('nl-gemeente');
	}//end rules()

	private function refusal(callable $call): string {
		try {
			$call();
		} catch (FlowTimerValidationException $e) {
			return $e->getMessage();
		}

		$this->fail('Expected a FlowTimerValidationException.');
	}//end refusal()

	public function testRulesNormaliseEveryKindAndReindex(): void {
		$rules = $this->rules()->validRules([
			'a' => ['kind' => 'fixed', 'month' => 4, 'day' => 27, 'name' => 'Koningsdag'],
			'b' => ['kind' => 'easter', 'offset' => -2],
			'c' => ['kind' => 'fixed', 'month' => 12, 'day' => 31],
			'd' => ['kind' => 'easter', 'offset' => 1, 'name' => 'Tweede paasdag'],
		]);

		$this->assertSame([
			['kind' => 'fixed', 'month' => 4, 'day' => 27, 'name' => 'Koningsdag'],
			['kind' => 'easter', 'offset' => -2, 'name' => 'easter'],
			['kind' => 'fixed', 'month' => 12, 'day' => 31, 'name' => 'fixed'],
			['kind' => 'easter', 'offset' => 1, 'name' => 'Tweede paasdag'],
		], $rules);
		$this->assertSame([], $this->rules()->validRules([]));
	}//end testRulesNormaliseEveryKindAndReindex()

	public function testRulesMustBeAListOfKnownKinds(): void {
		$this->assertSame("Working calendar 'nl-gemeente' rules must be an array.", $this->refusal(fn () => $this->rules()->validRules('fixed')));
		$this->assertSame(
			"Working calendar 'nl-gemeente' has a rule of unknown kind 'lunar'; known kinds: fixed, easter, observedShift.",
			$this->refusal(fn () => $this->rules()->validRules([['kind' => 'lunar']]))
		);
		$this->assertStringContainsString("unknown kind ''", $this->refusal(fn () => $this->rules()->validRules(['fixed'])));
		$this->assertStringContainsString(
			"unknown kind 'Fixed'",
			$this->refusal(fn () => $this->rules()->validRules([['kind' => 'Fixed', 'month' => 1, 'day' => 1]]))
		);
	}//end testRulesMustBeAListOfKnownKinds()

	public function testEasterNeedsAnIntegerOffset(): void {
		$this->assertSame(['kind' => 'easter', 'offset' => 0, 'name' => 'easter'], $this->rules()->validRules([['kind' => 'easter', 'offset' => 0]])[0]);
		foreach ([null, '1', 1.0] as $offset) {
			$this->assertSame(
				"Working calendar 'nl-gemeente': an easter rule requires an integer offset.",
				$this->refusal(fn () => $this->rules()->validRules([['kind' => 'easter', 'offset' => $offset]]))
			);
		}
	}//end testEasterNeedsAnIntegerOffset()

	public function testFixedMonthAndDayStayInsideTheirRanges(): void {
		$edges = $this->rules()->validRules([
			['kind' => 'fixed', 'month' => 1, 'day' => 1],
			['kind' => 'fixed', 'month' => 12, 'day' => 31],
		]);
		$this->assertSame([1, 1, 12, 31], [$edges[0]['month'], $edges[0]['day'], $edges[1]['month'], $edges[1]['day']]);

		foreach ([[0, 1], [13, 1], [1, 0], [1, 32], ['1', 1], [1, null]] as [$month, $day]) {
			$this->assertSame(
				"Working calendar 'nl-gemeente': a fixed rule requires an integer month 1..12 and day 1..31.",
				$this->refusal(fn () => $this->rules()->validRules([['kind' => 'fixed', 'month' => $month, 'day' => $day]]))
			);
		}
	}//end testFixedMonthAndDayStayInsideTheirRanges()

	public function testObservedShiftNestedOrFlatWithWeekdayNamesOrNumbers(): void {
		$rules = $this->rules()->validRules([
			['kind' => 'fixed', 'month' => 4, 'day' => 27, 'observedShift' => ['whenWeekday' => 'Sunday', 'days' => -1]],
			['kind' => 'observedShift', 'month' => 5, 'day' => 5, 'whenWeekday' => 6, 'days' => 2],
			['kind' => 'fixed', 'month' => 1, 'day' => 1, 'observedShift' => ['whenWeekday' => 1, 'days' => 0]],
			['kind' => 'fixed', 'month' => 1, 'day' => 2, 'observedShift' => ['whenWeekday' => 7, 'days' => 1]],
		]);

		$this->assertSame(['whenWeekday' => 7, 'days' => -1], $rules[0]['observedShift']);
		$this->assertSame(
			['kind' => 'observedShift', 'month' => 5, 'day' => 5, 'name' => 'observedShift', 'observedShift' => ['whenWeekday' => 6, 'days' => 2]],
			$rules[1]
		);
		$this->assertSame(['whenWeekday' => 1, 'days' => 0], $rules[2]['observedShift']);
		$this->assertSame(['whenWeekday' => 7, 'days' => 1], $rules[3]['observedShift']);
		$this->assertArrayNotHasKey('observedShift', $this->rules()->validRules([['kind' => 'fixed', 'month' => 1, 'day' => 1]])[0]);

		// An observedShift rule with a nested block uses the block, not flat keys.
		$nested = ['kind' => 'observedShift', 'month' => 5, 'day' => 5, 'whenWeekday' => 1, 'days' => 9];
		$nested['observedShift'] = ['whenWeekday' => 'saturday', 'days' => 2];
		$this->assertSame(['whenWeekday' => 6, 'days' => 2], $this->rules()->validRules([$nested])[0]['observedShift']);
	}//end testObservedShiftNestedOrFlatWithWeekdayNamesOrNumbers()

	private function shifted(mixed $shift): array {
		return ['kind' => 'fixed', 'month' => 1, 'day' => 1, 'observedShift' => $shift];
	}//end shifted()

	public function testObservedShiftRefusals(): void {
		$days = "Working calendar 'nl-gemeente': an observed shift requires whenWeekday and an integer days.";
		$weekday = "Working calendar 'nl-gemeente': observed shift whenWeekday must be a weekday name or ISO 1..7.";

		$this->assertSame(
			$days,
			$this->refusal(fn () => $this->rules()->validRules([['kind' => 'observedShift', 'month' => 1, 'day' => 1, 'whenWeekday' => 1]]))
		);
		$this->assertSame(
			$days,
			$this->refusal(fn () => $this->rules()->validRules([['kind' => 'fixed', 'month' => 1, 'day' => 1, 'observedShift' => 'sunday']]))
		);
		$this->assertSame(
			$days,
			$this->refusal(fn () => $this->rules()->validRules([$this->shifted(['whenWeekday' => 1, 'days' => '1'])]))
		);
		foreach (['zondag', 0, 8, null] as $when) {
			$this->assertSame(
				$weekday,
				$this->refusal(fn () => $this->rules()->validRules([$this->shifted(['whenWeekday' => $when, 'days' => 1])]))
			);
		}
	}//end testObservedShiftRefusals()

	public function testExceptionsAreDatedSortedAndNamed(): void {
		$this->assertSame(
			['2026-01-02' => 'exception', '2026-05-04' => 'Dodenherdenking', '2026-12-24' => 'exception'],
			$this->rules()->validExceptions(['2026-12-24', ['date' => '2026-05-04', 'name' => 'Dodenherdenking'], ['date' => '2026-01-02']])
		);
		$this->assertSame(['2026-01-02' => 'later'], $this->rules()->validExceptions(['2026-01-02', ['date' => '2026-01-02', 'name' => 'later']]));
		$this->assertSame([], $this->rules()->validExceptions([]));
	}//end testExceptionsAreDatedSortedAndNamed()

	public function testExceptionRefusals(): void {
		$this->assertSame(
			"Working calendar 'nl-gemeente' exceptions must be an array.",
			$this->refusal(fn () => $this->rules()->validExceptions('2026-01-01'))
		);
		$this->assertSame(
			"Working calendar 'nl-gemeente' has an exception that is not a Y-m-d date: ''2026-1-1''.",
			$this->refusal(fn () => $this->rules()->validExceptions(['2026-1-1']))
		);
		$this->assertStringEndsWith(": 'NULL'.", $this->refusal(fn () => $this->rules()->validExceptions([['name' => 'x']])));
		$this->assertStringEndsWith(": '20260101'.", $this->refusal(fn () => $this->rules()->validExceptions([20260101])));
		$this->assertStringContainsString('not a Y-m-d date', $this->refusal(fn () => $this->rules()->validExceptions(["2026-01-01\n"])));
		$this->assertStringContainsString('not a Y-m-d date', $this->refusal(fn () => $this->rules()->validExceptions(['x2026-01-01'])));
	}//end testExceptionRefusals()
}//end class
