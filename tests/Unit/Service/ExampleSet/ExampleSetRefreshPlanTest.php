<?php

/**
 * Unit tests for ExampleSetRefreshPlan, the planning step of ExampleSetChanges::refresh().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRefreshPlan;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ExampleSetRefreshPlanTest extends TestCase {

	private ExampleSetStore&MockObject $store;
	private ExampleSetRefreshPlan $plan;

	protected function setUp(): void {
		$this->store = $this->createMock(ExampleSetStore::class);
		$paths       = new ExampleSetPaths();
		$this->plan  = new ExampleSetRefreshPlan($paths, new ExampleSetChangeFields($this->store, $paths), new ExampleSetWrittenValue());
	}

	public function testAFieldThatStillHoldsWhatTheSetWroteIsWritten(): void {
		$result = $this->plan->plan(['title' => 'Old'], ['values' => ['title' => 'New'], 'written' => ['title' => 'Old']]);
		$this->assertSame(['todo' => ['title' => 'New'], 'left' => []], $result);
	}

	public function testAFieldThatAlreadyHoldsItsValueIsNeitherWrittenNorLeft(): void {
		$result = $this->plan->plan(['title' => 'Same'], ['values' => ['title' => 'Same'], 'written' => ['title' => 'Older']]);
		$this->assertSame(['todo' => [], 'left' => []], $result);
	}

	public function testAFieldSomebodyEditedIsLeftAndNamed(): void {
		$result = $this->plan->plan(['title' => 'Edited'], ['values' => ['title' => 'New'], 'written' => ['title' => 'Old']]);
		$this->assertSame(['todo' => [], 'left' => ['title']], $result);
	}

	public function testAFieldTheSetNeverWroteOrTheObjectLacksIsLeft(): void {
		$result = $this->plan->plan(['title' => 'Old'], ['values' => ['title' => 'New', 'missing' => 1], 'written' => ['missing' => 0]]);
		$this->assertSame(['todo' => [], 'left' => ['title', 'missing']], $result);
	}

	public function testStructuredValuesCompareInAnyKeyOrder(): void {
		$row    = ['address' => ['city' => 'Utrecht', 'street' => 'Plein']];
		$result = $this->plan->plan($row, ['values' => ['address' => ['street' => 'Plein', 'city' => 'Utrecht']], 'written' => []]);
		$this->assertSame(['todo' => [], 'left' => []], $result);
	}

	public function testTheChangeNamesRegisterSchemaAndEveryStructuredTextField(): void {
		$this->store->expects($this->once())->method('textProperties')->with('reg', 'sch')->willReturn(['body']);
		$change = $this->plan->change(
			['register' => 'reg', 'schema' => 'sch', 'jsonFields' => ['a']],
			['body' => ['blocks' => []], 'a' => ['x' => 1]]
		);
		$this->assertSame('reg', $change['register']);
		$this->assertSame('sch', $change['schema']);
		$this->assertSame(['a', 'body'], $change['jsonFields']);
	}
}
