<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\RecomputeSelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A recompute job's selection survives the job argument: ids win over
 * filters, ids are strings without duplicates, a non-text actor is dropped,
 * and an argument naming nothing is the whole schema.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
#[CoversClass(RecomputeSelection::class)]
final class RecomputeSelectionTest extends TestCase {

	/**
	 * @return array<string, array{0: RecomputeSelection}>
	 */
	public static function selections(): array {
		return [
			'whole schema' => [RecomputeSelection::wholeSchema()],
			'ids with an actor' => [RecomputeSelection::ofIds(ids: ['a', 'b'], actor: 'anna')],
			'filters without an actor' => [RecomputeSelection::ofFilters(filters: ['status' => 'open'], actor: null)],
		];
	}//end selections()

	#[DataProvider('selections')]
	public function testASelectionRoundTripsThroughItsArgument(RecomputeSelection $selection): void {
		$this->assertEquals($selection, RecomputeSelection::fromArgument(argument: $selection->toArgument()));
	}//end testASelectionRoundTripsThroughItsArgument()

	public function testIdsAreStringsWithoutDuplicatesInTheirFirstOrder(): void {
		$this->assertSame(['7', 'a', '3'], RecomputeSelection::ofIds(ids: [7, 'a', '7', 3, 'a'], actor: null)->ids);
	}//end testIdsAreStringsWithoutDuplicatesInTheirFirstOrder()

	public function testIdsWinOverFilters(): void {
		$selection = RecomputeSelection::fromArgument(argument: ['ids' => ['x'], 'filters' => ['status' => 'open'], 'actor' => 'kees']);

		$this->assertSame([['x'], [], 'kees'], [$selection->ids, $selection->filters, $selection->actor]);
	}//end testIdsWinOverFilters()

	public function testAnEmptyIdListStaysAnIdSelection(): void {
		$this->assertSame([], RecomputeSelection::fromArgument(argument: ['ids' => []])->ids);
	}//end testAnEmptyIdListStaysAnIdSelection()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function wholeSchemaArguments(): array {
		return [
			'empty' => [[]],
			'ids not a list' => [['ids' => 'a,b']],
			'filters not a map' => [['filters' => 'status=open']],
			'an actor that is not text' => [['actor' => 42]],
		];
	}//end wholeSchemaArguments()

	/**
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	#[DataProvider('wholeSchemaArguments')]
	public function testAnArgumentNamingNothingUsableIsTheWholeSchema(array $argument): void {
		$this->assertSame(['ids' => null, 'filters' => [], 'actor' => null], RecomputeSelection::fromArgument(argument: $argument)->toArgument());
	}//end testAnArgumentNamingNothingUsableIsTheWholeSchema()
}//end class
