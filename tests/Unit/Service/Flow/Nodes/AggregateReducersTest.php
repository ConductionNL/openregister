<?php

/**
 * Unit tests for AggregateReducers: the edges of grouping and of each reduce operation
 * that AggregateHelpersTest does not reach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md#requirement-an-aggregate-step-groups-items-and-reduces-each-group-to-one-item-g-or7
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateReducers;
use PHPUnit\Framework\TestCase;

/**
 * Grouping by several and by missing paths, and the empty, rounding, comparison and
 * de-duplication edges of sum, min, max, count and collect.
 */
class AggregateReducersTest extends TestCase {

	/**
	 * The reducers under test.
	 *
	 * @var AggregateReducers
	 */
	private AggregateReducers $reducers;

	protected function setUp(): void {
		$this->reducers = new AggregateReducers();
	}

	/**
	 * Reduce one group of records with one reducer and return its result.
	 *
	 * @param array<int, mixed>    $records The group's records.
	 * @param array<string, mixed> $reducer The reducer.
	 *
	 * @return mixed
	 */
	private function one(array $records, array $reducer): mixed {
		return $this->reducers->reduce(['key' => [], 'records' => $records], ['out' => $reducer])['out'];
	}

	public function testGroupsSplitOnEveryGroupByPath(): void {
		$groups = $this->reducers->groups([
			[FlowItems::JSON => ['c' => 'a', 'y' => 2026]],
			[FlowItems::JSON => ['c' => 'a', 'y' => 2025]],
			[FlowItems::JSON => ['c' => 'a', 'y' => 2026, 'v' => 1]],
		], ['c', 'y']);

		$this->assertSame([['c' => 'a', 'y' => 2026], ['c' => 'a', 'y' => 2025]], array_column($groups, 'key'));
		$this->assertCount(2, $groups[0]['records']);
		$this->assertSame([0, 1], array_column($groups, 'first'));
	}

	public function testAMissingPathOrMissingJsonGroupsUnderNull(): void {
		$groups = $this->reducers->groups([
			[FlowItems::JSON => ['other' => 1]],
			['binary' => 'no json at all'],
			[FlowItems::JSON => ['c' => 'a']],
		], ['c']);

		$this->assertCount(2, $groups);
		$this->assertSame(['c' => null], $groups[0]['key']);
		$this->assertSame([['other' => 1], []], $groups[0]['records']);
		$this->assertSame(['c' => 'a'], $groups[1]['key']);
	}

	public function testWithoutGroupByEveryItemFallsInOneGroup(): void {
		$groups = $this->reducers->groups([[FlowItems::JSON => ['v' => 1]], [FlowItems::JSON => ['v' => 2]]], []);

		$this->assertCount(1, $groups);
		$this->assertSame([], $groups[0]['key']);
		$this->assertSame([['v' => 1], ['v' => 2]], $groups[0]['records']);
	}

	public function testTheGroupKeyIsWrittenAsNestedFieldsBesideTheReducedValues(): void {
		$record = $this->reducers->reduce(
			['key' => ['client.id' => 3, 'period' => '2026-12'], 'records' => [['h' => 2], ['h' => 3]]],
			['hours' => ['op' => 'sum', 'path' => 'h']]
		);

		$this->assertSame(['client' => ['id' => 3], 'period' => '2026-12', 'hours' => 5.0], $record);
	}

	public function testSumOfNothingIsZeroAndSkipsWhatIsNotNumeric(): void {
		$this->assertSame(0.0, $this->one([], ['op' => 'sum', 'path' => 'v']));
		$this->assertSame(0.0, $this->one([['v' => 'abc'], ['v' => true], ['w' => 4]], ['op' => 'sum', 'path' => 'v']));
		$this->assertSame(4.5, $this->one([['v' => '1.5'], ['v' => 3]], ['op' => 'sum', 'path' => 'v']));
	}

	public function testSumRoundsOnlyWithAnIntegerRound(): void {
		$records = [['v' => 1.26], ['v' => 1.0]];

		$this->assertSame(2.3, $this->one($records, ['op' => 'sum', 'path' => 'v', 'round' => 1]));
		$this->assertSame(2.0, $this->one($records, ['op' => 'sum', 'path' => 'v', 'round' => 0]));
		$this->assertEqualsWithDelta(2.26, $this->one($records, ['op' => 'sum', 'path' => 'v', 'round' => '1']), 0.000001);
	}

	public function testMinAndMaxCompareNumericStringsAsNumbers(): void {
		$records = [['v' => '9'], ['v' => '10'], ['v' => 2]];

		$this->assertSame('10', $this->one($records, ['op' => 'max', 'path' => 'v']));
		$this->assertSame(2, $this->one($records, ['op' => 'min', 'path' => 'v']));
	}

	public function testMinAndMaxCompareOtherTextAsStrings(): void {
		$records = [['v' => 'pear'], ['v' => 'apple'], ['v' => 'quince']];

		$this->assertSame('apple', $this->one($records, ['op' => 'min', 'path' => 'v']));
		$this->assertSame('quince', $this->one($records, ['op' => 'max', 'path' => 'v']));
	}

	public function testMinAndMaxIgnoreNonScalarsAndGiveNullWhenNothingIsLeft(): void {
		$this->assertNull($this->one([], ['op' => 'max', 'path' => 'v']));
		$this->assertNull($this->one([['v' => ['a' => 1]], ['w' => 1]], ['op' => 'min', 'path' => 'v']));
		$this->assertSame(5, $this->one([['v' => ['a' => 9]], ['v' => 5]], ['op' => 'max', 'path' => 'v']));
	}

	public function testOnTiesTheFirstValueWins(): void {
		$this->assertSame('1', $this->one([['v' => '1'], ['v' => 1], ['v' => 1.0]], ['op' => 'max', 'path' => 'v']));
	}

	public function testCountWithABlankPathCountsTheRecords(): void {
		$this->assertSame(2, $this->one([['a' => null], []], ['op' => 'count', 'path' => '  ']));
		$this->assertSame(0, $this->one([['a' => null], []], ['op' => 'count', 'path' => 'a']));
	}

	public function testUniqueCollectKeepsTheFirstOfEqualValuesIncludingArrays(): void {
		$records = [['t' => ['k' => 1]], ['t' => 'x'], ['t' => ['k' => 1]], ['t' => 'x'], ['t' => 1], ['t' => '1']];

		$this->assertSame([['k' => 1], 'x', 1, '1'], $this->one($records, ['op' => 'collect', 'path' => 't', 'unique' => true]));
	}

	public function testUniqueMustBeTrueItselfToDeduplicate(): void {
		$records = [['t' => 'x'], ['t' => 'x']];

		$this->assertSame(['x', 'x'], $this->one($records, ['op' => 'collect', 'path' => 't', 'unique' => 'yes']));
	}
}
