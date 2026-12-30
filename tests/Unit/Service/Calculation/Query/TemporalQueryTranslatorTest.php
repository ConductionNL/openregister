<?php

/**
 * Filters and sorts on temporal calculations become conditions on stored dates.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation\Query
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\Query;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Calculation\Query\CalculationTranslation;
use OCA\OpenRegister\Service\Calculation\Query\DateDifference;
use OCA\OpenRegister\Service\Calculation\Query\DifferenceBounds;
use OCA\OpenRegister\Service\Calculation\Query\DifferenceUnit;
use OCA\OpenRegister\Service\Calculation\Query\TemporalOrder;
use OCA\OpenRegister\Service\Calculation\Query\TemporalPredicate;
use OCA\OpenRegister\Service\Calculation\Query\TemporalOperands;
use OCA\OpenRegister\Service\Calculation\Query\TemporalQueryTranslator;
use OCA\OpenRegister\Service\Calculation\Query\UntranslatableCalculationException;
use OCA\OpenRegister\Service\Calculation\Query\ValueComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
#[CoversClass(TemporalQueryTranslator::class)]
#[CoversClass(CalculationTranslation::class)]
#[CoversClass(TemporalOperands::class)]
#[CoversClass(DifferenceBounds::class)]
#[CoversClass(DifferenceUnit::class)]
#[CoversClass(ValueComparison::class)]
#[CoversClass(TemporalPredicate::class)]
#[CoversClass(TemporalOrder::class)]
#[CoversClass(DateDifference::class)]
#[CoversClass(UntranslatableCalculationException::class)]
final class TemporalQueryTranslatorTest extends TestCase {

	private const NOW = '2026-12-30T12:00:00+00:00';

	private TemporalQueryTranslator $translator;

	private DateTimeImmutable $now;

	protected function setUp(): void {
		$this->translator = new TemporalQueryTranslator();
		$this->now        = new DateTimeImmutable(self::NOW);
	}//end setUp()

	public function testOverdueSelectsTheCaseWhoseDeadlinePassed(): void {
		$predicate = $this->translation(name: 'isOverdue')->filter(expression: ['lt' => [['prop' => 'dueDate'], ['now' => []]]], wanted: true);

		$this->assertSame('compare', $predicate->kind);
		$this->assertSame(['dueDate'], $predicate->properties);
		$this->assertSame('<', $predicate->operator);
		$this->assertEquals($this->now, $predicate->value);

		$cases = ['yesterday' => '-1 day', 'tomorrow' => '+1 day', 'next week' => '+7 days'];
		$this->assertSame(['yesterday'], $this->matching(predicate: $predicate, offsets: $cases));
	}//end testOverdueSelectsTheCaseWhoseDeadlinePassed()

	public function testNotOverdueKeepsCasesWithoutADeadline(): void {
		$predicate = $this->translation(name: 'isOverdue')->filter(expression: ['lt' => ['@self.dueDate', 'now']], wanted: false);

		$this->assertSame('not', $predicate->kind);
		$cases = ['yesterday' => '-1 day', 'tomorrow' => '+1 day', 'none' => null];
		$this->assertSame(['tomorrow', 'none'], $this->matching(predicate: $predicate, offsets: $cases));
	}//end testNotOverdueKeepsCasesWithoutADeadline()

	public function testNowOnTheLeftFlipsTheComparison(): void {
		$predicate = $this->translation(name: 'isOverdue')->filter(expression: ['gt' => [['now' => []], ['prop' => 'dueDate']]], wanted: true);

		$this->assertSame('<', $predicate->operator);
		$this->assertSame(['dueDate'], $predicate->properties);
	}//end testNowOnTheLeftFlipsTheComparison()

	public function testCoalesceOfDatesComparesTheFirstThatIsSet(): void {
		$predicate = $this->translation(name: 'isLate')->filter(expression: ['lte' => [['coalesce' => [['prop' => 'extendedDueDate'], ['prop' => 'dueDate']]], ['now' => []]]], wanted: true);

		$this->assertSame(['extendedDueDate', 'dueDate'], $predicate->properties);
		$this->assertSame('<=', $predicate->operator);
	}//end testCoalesceOfDatesComparesTheFirstThatIsSet()

	public function testAndWithAnEqualityOnAPlainProperty(): void {
		$predicate = $this->translation(name: 'isOverdueOpen')->filter(expression: ['and' => [['eq' => [['prop' => 'status'], 'open']], ['lt' => [['prop' => 'dueDate'], ['now' => []]]]]], wanted: true);

		$this->assertSame('all', $predicate->kind);
		$this->assertSame('equals', $predicate->children[0]->kind);
		$this->assertSame(['status'], $predicate->children[0]->properties);
		$this->assertSame('open', $predicate->children[0]->value);
		$this->assertSame('compare', $predicate->children[1]->kind);
	}//end testAndWithAnEqualityOnAPlainProperty()

	public function testALiteralDateIsAFixedMoment(): void {
		$predicate = $this->translation(name: 'beforeCutOff')->filter(expression: ['lt' => [['prop' => 'receivedAt'], ['lit' => '2027-01-01']]], wanted: true);

		$this->assertEquals(new DateTimeImmutable('2027-01-01'), $predicate->value);
	}//end testALiteralDateIsAFixedMoment()

	/**
	 * Due within three days: dateDiff truncates, so 3 days and 23 hours still counts as 3.
	 */
	public function testDateDiffAgainstANumberMatchesTheEvaluatorsTruncation(): void {
		$predicate = $this->translation(name: 'dueSoon')->filter(expression: ['lte' => [['dateDiff' => ['from' => 'now', 'to' => '@self.dueDate', 'unit' => 'days']], 3]], wanted: true);

		$cases = [
			'3d23h' => '+3 days +23 hours',
			'4d'    => '+4 days',
			'past'  => '-10 days',
		];
		$this->assertSame(['3d23h', 'past'], $this->matching(predicate: $predicate, offsets: $cases));
	}//end testDateDiffAgainstANumberMatchesTheEvaluatorsTruncation()

	/**
	 * @return array<string, array{string, int, array<string, string>, list<string>}>
	 */
	public static function differenceCases(): array {
		$offsets = [
			'-2d'    => '-2 days',
			'-1d12h' => '-1 day -12 hours',
			'-12h'   => '-12 hours',
			'+12h'   => '+12 hours',
			'+1d'    => '+1 day',
			'+1d12h' => '+1 day +12 hours',
			'+2d'    => '+2 days',
		];

		return [
			'equal to 0 counts the day either side'  => ['=', 0, $offsets, ['-12h', '+12h']],
			'equal to 1'                             => ['=', 1, $offsets, ['+1d', '+1d12h']],
			'equal to -1'                            => ['=', -1, $offsets, ['-1d12h']],
			'greater than 0'                         => ['>', 0, $offsets, ['+1d', '+1d12h', '+2d']],
			'less than 0'                            => ['<', 0, $offsets, ['-2d', '-1d12h']],
			'at least -1'                            => ['>=', -1, $offsets, ['-1d12h', '-12h', '+12h', '+1d', '+1d12h', '+2d']],
			'at most 1'                              => ['<=', 1, $offsets, ['-2d', '-1d12h', '-12h', '+12h', '+1d', '+1d12h']],
		];
	}//end differenceCases()

	/**
	 * @param array<string, string> $offsets
	 * @param list<string>          $expected
	 */
	#[DataProvider('differenceCases')]
	public function testDateDiffInDaysSelectsWhatTheEvaluatorWouldCompute(string $operator, int $value, array $offsets, array $expected): void {
		$predicate = $this->translation(name: 'daysRemaining')->filterValue(expression: ['dateDiff' => ['from' => 'now', 'to' => '@self.dueDate', 'unit' => 'days']], comparison: new ValueComparison(operator: $operator, value: $value));

		$this->assertSame($expected, $this->matching(predicate: $predicate, offsets: $offsets));
		foreach ($offsets as $label => $offset) {
			$days     = intdiv($this->now->modify($offset)->getTimestamp() - $this->now->getTimestamp(), 86400);
			$computed = match ($operator) {
				'=' => $days === $value,
				'>' => $days > $value,
				'<' => $days < $value,
				'>=' => $days >= $value,
				default => $days <= $value,
			};
			$this->assertSame($computed, in_array($label, $expected, true), $label);
		}
	}//end testDateDiffInDaysSelectsWhatTheEvaluatorWouldCompute()

	public function testDiffDaysRoundsDownLikeTheEvaluator(): void {
		$predicate = $this->translation(name: 'daysOverdue')->filterValue(expression: ['diffDays' => [['now' => []], ['prop' => 'dueDate']]], comparison: new ValueComparison(operator: '>=', value: 1));

		$cases = ['-12h' => '-12 hours', '-1d' => '-1 day', '-3d' => '-3 days', '+1d' => '+1 day'];
		$this->assertSame(['-1d', '-3d'], $this->matching(predicate: $predicate, offsets: $cases));
	}//end testDiffDaysRoundsDownLikeTheEvaluator()

	public function testSortingOnDaysRemainingSortsOnTheDueDate(): void {
		$order = $this->translation(name: 'daysRemaining')->order(expression: ['dateDiff' => ['from' => 'now', 'to' => '@self.dueDate', 'unit' => 'days']], direction: 'asc');

		$this->assertSame(['dueDate'], $order->properties);
		$this->assertSame('ASC', $order->direction);
	}//end testSortingOnDaysRemainingSortsOnTheDueDate()

	public function testSortingOnTimeSinceAStoredDateReversesTheDirection(): void {
		$order = $this->translation(name: 'daysOpen')->order(expression: ['dateDiff' => ['from' => ['prop' => 'openedAt'], 'to' => ['now' => []], 'unit' => 'hours']], direction: 'asc');

		$this->assertSame(['openedAt'], $order->properties);
		$this->assertSame('DESC', $order->direction);
	}//end testSortingOnTimeSinceAStoredDateReversesTheDirection()

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function untranslatable(): array {
		return [
			'months are calendar based' => [['dateDiff' => ['from' => 'now', 'to' => '@self.dueDate', 'unit' => 'months']]],
			'two stored dates'          => [['lt' => [['prop' => 'startDate'], ['prop' => 'dueDate']]]],
			'an operator without query' => [['formatDate' => [['now' => []], 'Y']]],
			'a reference to another object' => [['lt' => [['prop' => '@ref.case.dueDate'], ['now' => []]]]],
		];
	}//end untranslatable()

	#[DataProvider('untranslatable')]
	public function testAnUntranslatableCalculationIsRefusedByName(mixed $expression): void {
		try {
			$this->translation(name: 'escalationTier')->filter(expression: $expression, wanted: true);
			$this->fail('The translator accepted an expression it cannot express.');
		} catch (UntranslatableCalculationException $exception) {
			$this->assertSame('escalationTier', $exception->calculation);
			$this->assertStringContainsString('"escalationTier"', $exception->getMessage());
		}
	}//end testAnUntranslatableCalculationIsRefusedByName()

	public function testSortingOnAnUntranslatableCalculationIsRefused(): void {
		$this->expectException(UntranslatableCalculationException::class);
		$this->expectExceptionMessage('"tier"');

		$this->translation(name: 'tier')->order(expression: ['if' => [true, 1, 2]], direction: 'asc');
	}//end testSortingOnAnUntranslatableCalculationIsRefused()

	private function translation(string $name): CalculationTranslation {
		return $this->translator->forCalculation(name: $name, now: $this->now);
	}//end translation()

	/**
	 * Apply a predicate in PHP to rows that hold dueDate at an offset from now.
	 *
	 * @param array<string, string|null> $offsets Label to offset, or null for no date.
	 *
	 * @return list<string> The labels whose row matches.
	 */
	private function matching(TemporalPredicate $predicate, array $offsets): array {
		$labels = [];
		foreach ($offsets as $label => $offset) {
			$row = ['dueDate' => $offset === null ? null : $this->now->modify($offset)];
			if ($this->holds(predicate: $predicate, row: $row) === true) {
				$labels[] = $label;
			}
		}

		return $labels;
	}//end matching()

	/**
	 * @param array<string, mixed> $row
	 */
	private function holds(TemporalPredicate $predicate, array $row): bool {
		return match ($predicate->kind) {
			'all' => array_reduce($predicate->children, fn (bool $carry, TemporalPredicate $child): bool => $carry && $this->holds($child, $row), true),
			'not' => $this->holds($predicate->children[0], $row) === false,
			'equals' => ($row[$predicate->properties[0]] ?? null) === $predicate->value,
			default => $this->compares(predicate: $predicate, row: $row),
		};
	}//end holds()

	/**
	 * @param array<string, mixed> $row
	 */
	private function compares(TemporalPredicate $predicate, array $row): bool {
		$date = null;
		foreach ($predicate->properties as $property) {
			$date ??= $row[$property] ?? null;
		}

		if ($date === null) {
			return false;
		}

		return match ($predicate->operator) {
			'<' => $date < $predicate->value,
			'<=' => $date <= $predicate->value,
			'>' => $date > $predicate->value,
			default => $date >= $predicate->value,
		};
	}//end compares()
}//end class
