<?php

/**
 * A list request's filters and sorts on calculations that are not stored.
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
use OCA\OpenRegister\Service\Calculation\Query\UntranslatableCalculationException;
use OCA\OpenRegister\Service\Calculation\Query\VirtualCalculationFilters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
#[CoversClass(VirtualCalculationFilters::class)]
final class VirtualCalculationFiltersTest extends TestCase {

	private VirtualCalculationFilters $filters;

	private DateTimeImmutable $now;

	protected function setUp(): void {
		$this->now     = new DateTimeImmutable('2026-12-30T12:00:00Z');
		$this->filters = new VirtualCalculationFilters(
			properties: [
				'dueDate'       => ['type' => 'string', 'format' => 'date-time'],
				'isOverdue'     => ['type' => 'boolean', 'calculation' => ['expression' => ['lt' => [['prop' => 'dueDate'], ['now' => []]]], 'materialise' => false]],
				'daysRemaining' => [
					'type'        => 'integer',
					'calculation' => ['expression' => ['dateDiff' => ['from' => 'now', 'to' => '@self.dueDate', 'unit' => 'days']], 'materialise' => false],
				],
				'total'         => ['type' => 'number', 'calculation' => ['expression' => ['add' => [1, 2]]]],
			],
			now: $this->now
		);
	}//end setUp()

	public function testIsOverdueTrueComparesTheDeadlineWithNow(): void {
		$predicate = $this->filters->predicate(name: 'isOverdue', value: 'true');

		$this->assertSame('compare', $predicate->kind);
		$this->assertSame(['dueDate'], $predicate->properties);
		$this->assertSame('<', $predicate->operator);
		$this->assertEquals($this->now, $predicate->value);
	}//end testIsOverdueTrueComparesTheDeadlineWithNow()

	public function testIsOverdueFalseIsTheOpposite(): void {
		$this->assertSame('not', $this->filters->predicate(name: 'isOverdue', value: 'False')->kind);
	}//end testIsOverdueFalseIsTheOpposite()

	public function testANumberFiltersADateDifference(): void {
		$predicate = $this->filters->predicate(name: 'daysRemaining', value: '3');

		$this->assertSame('all', $predicate->kind);
		$this->assertCount(1, $predicate->children);
		$this->assertSame('all', $predicate->children[0]->kind, 'eq 3 is a range of one day');
	}//end testANumberFiltersADateDifference()

	public function testAnOperatorMapGivesOneConditionPerOperator(): void {
		$predicate = $this->filters->predicate(name: 'daysRemaining', value: ['gte' => '1', 'lt' => 5]);

		$this->assertCount(2, $predicate->children);
		$this->assertSame('>=', $predicate->children[0]->operator);
		$this->assertEquals($this->now->modify('+1 day'), $predicate->children[0]->value);
		$this->assertSame('<', $predicate->children[1]->operator);
		$this->assertEquals($this->now->modify('+5 days'), $predicate->children[1]->value);
	}//end testAnOperatorMapGivesOneConditionPerOperator()

	public function testSortingOnDaysRemainingSortsOnTheDueDate(): void {
		$order = $this->filters->order(name: 'daysRemaining', direction: 'asc');

		$this->assertSame(['dueDate'], $order->properties);
		$this->assertSame('ASC', $order->direction);
	}//end testSortingOnDaysRemainingSortsOnTheDueDate()

	public function testStoredPropertiesAndMaterialisedCalculationsAreLeftAlone(): void {
		$this->assertNull($this->filters->predicate(name: 'dueDate', value: '2026-12-30'));
		$this->assertNull($this->filters->predicate(name: 'total', value: 3));
		$this->assertNull($this->filters->order(name: 'total', direction: 'asc'));
		$this->assertNull($this->filters->predicate(name: 'unknown', value: 1));
	}//end testStoredPropertiesAndMaterialisedCalculationsAreLeftAlone()

	public function testAValueThatIsNoNumberIsRefusedByName(): void {
		foreach (['soon', ['between' => 3], [], ['gte' => 'x']] as $value) {
			try {
				$this->filters->predicate(name: 'daysRemaining', value: $value);
				$this->fail('Accepted '.json_encode($value));
			} catch (UntranslatableCalculationException $exception) {
				$this->assertSame('daysRemaining', $exception->calculation);
			}
		}
	}//end testAValueThatIsNoNumberIsRefusedByName()
}//end class
