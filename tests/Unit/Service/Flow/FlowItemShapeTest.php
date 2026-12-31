<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItemShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Direct tests of FlowItemShape: how a step's return value becomes a
 * well-formed item list, and how the output and branch tags are read and set.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
final class FlowItemShapeTest extends TestCase {

	/**
	 * Values that are not a non-empty array end the branch with no items.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function emptyValues(): array {
		return [
			'null'         => [null],
			'string'       => ['text'],
			'int'          => [3],
			'empty array'  => [[]],
		];
	}//end emptyValues()

	/**
	 * A non-array or empty return gives an empty item list.
	 *
	 * @param mixed $value The step's return value.
	 *
	 * @return void
	 */
	#[DataProvider('emptyValues')]
	public function testNothingUsableGivesNoItems(mixed $value): void {
		self::assertSame(expected: [], actual: FlowItemShape::normalise(value: $value));
	}//end testNothingUsableGivesNoItems()

	/**
	 * A bare record is wrapped as the json of one item, paired to the given input.
	 *
	 * @return void
	 */
	public function testABareRecordBecomesOneItem(): void {
		$items = FlowItemShape::normalise(value: ['a' => 1], fromItemIndex: 4);

		self::assertSame(
			expected: [['json' => ['a' => 1], 'binary' => [], 'pairedItem' => ['item' => 4]]],
			actual: $items
		);
	}//end testABareRecordBecomesOneItem()

	/**
	 * A single item keeps its json, binary, output and branch.
	 *
	 * @return void
	 */
	public function testASingleItemIsWrappedWithItsTags(): void {
		$items = FlowItemShape::normalise(
			value: ['json' => ['id' => 'x'], 'binary' => ['f' => 'data'], 'output' => 'yes', 'branch' => 'left'],
		);

		self::assertSame(
			expected: [[
				'json'       => ['id' => 'x'],
				'binary'     => ['f' => 'data'],
				'pairedItem' => null,
				'output'     => 'yes',
				'branch'     => 'left',
			]],
			actual: $items
		);
	}//end testASingleItemIsWrappedWithItsTags()

	/**
	 * In a list, non-array members are skipped and each member pairs to its
	 * own position when no input index is known.
	 *
	 * @return void
	 */
	public function testAListSkipsNonArraysAndPairsByPosition(): void {
		$items = FlowItemShape::normalise(value: [['a' => 1], 'junk', ['json' => ['b' => 2]]]);

		self::assertCount(expectedCount: 2, haystack: $items);
		self::assertSame(expected: ['a' => 1], actual: $items[0]['json']);
		self::assertSame(expected: ['item' => 0], actual: $items[0]['pairedItem']);
		self::assertSame(expected: ['b' => 2], actual: $items[1]['json']);
		self::assertSame(expected: ['item' => 2], actual: $items[1]['pairedItem']);
	}//end testAListSkipsNonArraysAndPairsByPosition()

	/**
	 * A known input index wins over the list position for every member.
	 *
	 * @return void
	 */
	public function testAListPairsToTheKnownInputIndex(): void {
		$items = FlowItemShape::normalise(value: [['a' => 1], ['a' => 2]], fromItemIndex: 7);

		self::assertSame(expected: ['item' => 7], actual: $items[0]['pairedItem']);
		self::assertSame(expected: ['item' => 7], actual: $items[1]['pairedItem']);
	}//end testAListPairsToTheKnownInputIndex()

	/**
	 * Provenance the step tracked itself, as `{item: n}` or a bare int, is kept.
	 *
	 * @return void
	 */
	public function testTrackedProvenanceIsKept(): void {
		$items = FlowItemShape::normalise(
			value: [
				['json' => ['a' => 1], 'pairedItem' => ['item' => '5']],
				['json' => ['a' => 2], 'pairedItem' => 9],
				['json' => ['a' => 3], 'pairedItem' => 'bad'],
			],
			fromItemIndex: 1
		);

		self::assertSame(expected: ['item' => 5], actual: $items[0]['pairedItem']);
		self::assertSame(expected: ['item' => 9], actual: $items[1]['pairedItem']);
		self::assertSame(expected: ['item' => 1], actual: $items[2]['pairedItem']);
	}//end testTrackedProvenanceIsKept()

	/**
	 * An ordinary item keeps its exact three-key shape; an output tag is added only when set.
	 *
	 * @return void
	 */
	public function testItemAddsTheOutputOnlyWhenSet(): void {
		self::assertSame(
			expected: ['json' => ['a' => 1], 'binary' => [], 'pairedItem' => null],
			actual: FlowItemShape::item(json: ['a' => 1])
		);
		self::assertArrayNotHasKey(
			key: 'output',
			array: FlowItemShape::item(json: [], options: new FlowItemOptions(output: ''))
		);
		self::assertSame(
			expected: ['json' => [], 'binary' => ['b'], 'pairedItem' => ['item' => 2], 'output' => 'no'],
			actual: FlowItemShape::item(json: [], options: new FlowItemOptions(binary: ['b'], fromItemIndex: 2, output: 'no'))
		);
	}//end testItemAddsTheOutputOnlyWhenSet()

	/**
	 * The output and branch readers answer only a non-empty string.
	 *
	 * @return void
	 */
	public function testOutputAndBranchReadersNeedANonEmptyString(): void {
		self::assertSame(expected: 'yes', actual: FlowItemShape::outputOf(member: ['output' => 'yes']));
		self::assertNull(actual: FlowItemShape::outputOf(member: ['output' => '']));
		self::assertNull(actual: FlowItemShape::outputOf(member: ['output' => 1]));
		self::assertNull(actual: FlowItemShape::outputOf(member: []));

		self::assertSame(expected: 'left', actual: FlowItemShape::branchOf(member: ['branch' => 'left']));
		self::assertNull(actual: FlowItemShape::branchOf(member: ['branch' => '']));
		self::assertNull(actual: FlowItemShape::branchOf(member: ['branch' => ['x']]));
	}//end testOutputAndBranchReadersNeedANonEmptyString()

	/**
	 * onBranch records a branch and leaves the item unchanged without one.
	 *
	 * @return void
	 */
	public function testOnBranchSetsOnlyARealBranch(): void {
		$item = ['json' => []];

		self::assertSame(expected: ['json' => [], 'branch' => 'b1'], actual: FlowItemShape::onBranch(item: $item, branch: 'b1'));
		self::assertSame(expected: $item, actual: FlowItemShape::onBranch(item: $item, branch: null));
		self::assertSame(expected: $item, actual: FlowItemShape::onBranch(item: $item, branch: ''));
	}//end testOnBranchSetsOnlyARealBranch()
}//end class
