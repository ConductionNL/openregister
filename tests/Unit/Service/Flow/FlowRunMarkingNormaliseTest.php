<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowRunValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A stored marking is read as `place => tokens`: a list of places holds one
 * token each, a map keeps its counts with at least one token per place, and
 * anything that is not an array is an empty marking.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
 */
#[CoversClass(FlowRunValues::class)]
final class FlowRunMarkingNormaliseTest extends TestCase {

	/**
	 * @return array<string, array{0: mixed, 1: array<string, int>}>
	 */
	public static function markings(): array {
		return [
			'null' => [null, []],
			'a string' => ['review', []],
			'empty' => [[], []],
			'a list of places' => [['start', 'review'], ['start' => 1, 'review' => 1]],
			'a list naming a place twice' => [['review', 'review'], ['review' => 1]],
			'a map of counts' => [['review' => 2, 'approve' => 1], ['review' => 2, 'approve' => 1]],
			'counts as text' => [['review' => '3'], ['review' => 3]],
			'zero and negative counts become one' => [['review' => 0, 'approve' => -4], ['review' => 1, 'approve' => 1]],
			'a non-numeric count becomes one' => [['review' => 'many'], ['review' => 1]],
			'a list and a map mixed' => [[0 => 'start', 'review' => 2], ['start' => 1, 'review' => 2]],
			'a numeric place name in a list' => [[7], ['7' => 1]],
		];
	}//end markings()

	/**
	 * @param mixed              $places   The stored value.
	 * @param array<string, int> $expected The marking.
	 *
	 * @return void
	 */
	#[DataProvider('markings')]
	public function testAStoredMarkingIsNormalised(mixed $places, array $expected): void {
		$this->assertSame($expected, FlowRunValues::normaliseMarking(places: $places));
	}//end testAStoredMarkingIsNormalised()
}//end class
