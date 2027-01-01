<?php

/**
 * Direct tests for FlowItemPlacement::pinnedItems: which pins a step runs on.
 *
 * A run's own pins (in its context) win over the pins stored on the flow, a
 * step named in neither is not pinned, and a pin pinned to "nothing" is still
 * a pin (an empty item list, not null), so the step is skipped with no items.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/flow-pins/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItemPlacement;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowItemPlacement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowItemPlacementPinnedItemsTest extends TestCase {

	/**
	 * A pass over the given flow, with the given run context.
	 *
	 * @param array<string, mixed> $flow    The flow.
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return FlowWalkPass
	 */
	private function pass(array $flow, array $context=[]): FlowWalkPass {
		$pass = new FlowWalkPass($flow, $this->createMock(Workflow::class), (object)[], $this->createMock(FlowStepDispatcher::class));
		$pass->context = $context;
		return $pass;
	}//end pass()

	/**
	 * A step named in neither the run's pins nor the flow's is not pinned.
	 *
	 * @return void
	 */
	public function testAStepWithoutAPinIsNotPinned(): void {
		$pass = $this->pass(['id' => 'f-1', 'pins' => ['other' => ['a' => 1]]], ['pins' => ['elsewhere' => ['b' => 2]]]);

		$this->assertNull((new FlowItemPlacement())->pinnedItems($pass, 'fetch'));
	}//end testAStepWithoutAPinIsNotPinned()

	/**
	 * With no pins anywhere, nothing is pinned.
	 *
	 * @return void
	 */
	public function testNoPinsAtAllPinsNothing(): void {
		$this->assertNull((new FlowItemPlacement())->pinnedItems($this->pass(['id' => 'f-1']), 'fetch'));
	}//end testNoPinsAtAllPinsNothing()

	/**
	 * The flow's own pins apply when the run brings none.
	 *
	 * @return void
	 */
	public function testTheFlowsPinsApplyWhenTheRunHasNone(): void {
		$pass = $this->pass(['id' => 'f-1', 'pins' => ['fetch' => ['zaak' => 'Z-1']]]);

		$items = (new FlowItemPlacement())->pinnedItems($pass, 'fetch');

		$this->assertCount(1, $items);
		$this->assertSame(['zaak' => 'Z-1'], $items[0]['json']);
	}//end testTheFlowsPinsApplyWhenTheRunHasNone()

	/**
	 * A run's pins win over the flow's, even for a step only the flow pins.
	 *
	 * The run's `pins` map replaces the flow's as a whole; it is not merged
	 * step by step.
	 *
	 * @return void
	 */
	public function testTheRunsPinsReplaceTheFlowsPins(): void {
		$pass = $this->pass(
			['id' => 'f-1', 'pins' => ['fetch' => ['zaak' => 'from-flow'], 'only-flow' => ['x' => 1]]],
			['pins' => ['fetch' => ['zaak' => 'from-run']]]
		);
		$placement = new FlowItemPlacement();

		$this->assertSame(['zaak' => 'from-run'], $placement->pinnedItems($pass, 'fetch')[0]['json']);
		$this->assertNull($placement->pinnedItems($pass, 'only-flow'));
	}//end testTheRunsPinsReplaceTheFlowsPins()

	/**
	 * A pin of a list of records becomes one item per record, in order.
	 *
	 * @return void
	 */
	public function testAListPinBecomesOneItemPerRecord(): void {
		$pass = $this->pass(['id' => 'f-1'], ['pins' => ['fetch' => [['n' => 1], ['n' => 2], ['n' => 3]]]]);

		$items = (new FlowItemPlacement())->pinnedItems($pass, 'fetch');

		$this->assertSame([['n' => 1], ['n' => 2], ['n' => 3]], array_column($items, 'json'));
	}//end testAListPinBecomesOneItemPerRecord()

	/**
	 * A step pinned to nothing is pinned: an empty list, not null.
	 *
	 * @return void
	 */
	public function testAStepPinnedToNothingIsPinnedWithNoItems(): void {
		$pass = $this->pass(['id' => 'f-1'], ['pins' => ['fetch' => null]]);

		$this->assertSame([], (new FlowItemPlacement())->pinnedItems($pass, 'fetch'));
	}//end testAStepPinnedToNothingIsPinnedWithNoItems()
}//end class
