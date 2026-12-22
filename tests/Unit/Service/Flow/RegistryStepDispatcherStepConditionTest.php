<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowStepConditionReader;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Any step may carry `condition` + `conditionMode` beside its `onError`
 * (integriq#1969). The node runs only on the items the condition holds for;
 * in skip mode the others pass through unchanged, in drop mode they are
 * removed; and the step's own log entry always says how many.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
 */
class RegistryStepDispatcherStepConditionTest extends TestCase {

	/**
	 * The items the node was called with, or null when it was not called.
	 *
	 * @var array|null
	 */
	private ?array $seen = null;

	/**
	 * Four items, two of them new.
	 *
	 * @return array<int, array> The items.
	 */
	private function items(): array {
		return [
			FlowItems::item(json: ['id' => 1, 'status' => 'new']),
			FlowItems::item(json: ['id' => 2, 'status' => 'old']),
			FlowItems::item(json: ['id' => 3, 'status' => 'new']),
			FlowItems::item(json: ['id' => 4, 'status' => 'old']),
		];
	}//end items()

	/**
	 * Dispatch one step to a node that marks every item it is given.
	 *
	 * @param array $step    The step.
	 * @param array $items   The input items.
	 * @param array $context The run context.
	 *
	 * @return array The step's output.
	 */
	private function dispatch(array $step, array $items, array $context=[]): array {
		$node = $this->createMock(ICallFlowNode::class);
		$node->method('execute')->willReturnCallback(
			function (FlowNodeCall $call): array {
				$this->seen = $call->items;
				$out = [];
				foreach ($call->items as $index => $item) {
					$out[] = FlowItems::item(json: ($item['json'] + ['actioned' => true]), fromItemIndex: $index);
				}

				return $out;
			}
		);

		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($node);

		return (new RegistryStepDispatcher(registry: $registry))->dispatch($step, $items, $context);
	}//end dispatch()

	/**
	 * A step gated on status "new" in the given mode.
	 *
	 * @param string $mode The mode.
	 *
	 * @return array The step.
	 */
	private function gated(string $mode): array {
		return [
			'id' => 'write',
			'type' => 'test.node',
			'condition' => ['==' => [['var' => 'json.status'], 'new']],
			'conditionMode' => $mode,
		];
	}//end gated()

	/**
	 * Skip mode runs the node on matching items only, passes the rest through, and reports the accounting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-skip-mode-runs-the-node-on-the-matching-items-only
	 */
	public function testSkipRunsTheNodeOnMatchesAndPassesTheRestThroughUnchanged(): void {
		$report = new FlowStepReport();
		$out = $this->dispatch($this->gated('skip'), $this->items(), [FlowStepReport::CONTEXT_KEY => $report]);

		$this->assertSame([1, 3], array_map(static fn (array $item): int => $item['json']['id'], $this->seen));
		$this->assertCount(4, $out);

		$byId = [];
		foreach ($out as $item) {
			$byId[$item['json']['id']] = $item;
		}

		$this->assertTrue($byId[1]['json']['actioned']);
		$this->assertTrue($byId[3]['json']['actioned']);
		$this->assertSame(['id' => 2, 'status' => 'old'], $byId[2]['json']);
		$this->assertSame(['id' => 4, 'status' => 'old'], $byId[4]['json']);

		// Provenance names the step's own input index, not the node's renumbering.
		$this->assertSame(['item' => 0], $byId[1]['pairedItem']);
		$this->assertSame(['item' => 2], $byId[3]['pairedItem']);
		$this->assertSame(['item' => 1], $byId[2]['pairedItem']);
		$this->assertSame(['item' => 3], $byId[4]['pairedItem']);

		$detail = $report->take();
		$this->assertSame(['mode' => 'skip', 'in' => 4, 'matched' => 2, 'out' => 4, 'unactioned' => 2], $detail['condition']);
		$this->assertSame('4 in, 4 out, 2 unactioned', $detail['lines'][0]['message']);
	}//end testSkipRunsTheNodeOnMatchesAndPassesTheRestThroughUnchanged()

	/**
	 * Drop mode removes the items the condition does not hold for and reports the accounting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-drop-mode-removes-the-other-items-inline
	 */
	public function testDropRemovesTheItemsTheConditionDoesNotHoldFor(): void {
		$report = new FlowStepReport();
		$out = $this->dispatch($this->gated('drop'), $this->items(), [FlowStepReport::CONTEXT_KEY => $report]);

		$this->assertSame([1, 3], array_map(static fn (array $item): int => $item['json']['id'], $out));
		$this->assertSame(['item' => 2], $out[1]['pairedItem']);

		$detail = $report->take();
		$this->assertSame(['mode' => 'drop', 'in' => 4, 'matched' => 2, 'out' => 2, 'dropped' => 2], $detail['condition']);
		$this->assertSame('4 in, 2 out, 2 dropped', $detail['lines'][0]['message']);
	}//end testDropRemovesTheItemsTheConditionDoesNotHoldFor()

	public function testWhenNoItemMatchesTheNodeIsNotCalled(): void {
		$items = [FlowItems::item(json: ['status' => 'old']), FlowItems::item(json: ['status' => 'old'])];

		$report = new FlowStepReport();
		$this->assertSame([], $this->dispatch($this->gated('drop'), $items, [FlowStepReport::CONTEXT_KEY => $report]));
		$this->assertNull($this->seen);
		$this->assertSame('2 in, 0 out, 2 dropped', $report->take()['lines'][0]['message']);

		$skipped = $this->dispatch($this->gated('skip'), $items);
		$this->assertNull($this->seen);
		$this->assertCount(2, $skipped);
	}//end testWhenNoItemMatchesTheNodeIsNotCalled()

	public function testTheCountIsReportedAlsoWhenEveryItemMatches(): void {
		$items = [FlowItems::item(json: ['status' => 'new'])];

		$report = new FlowStepReport();
		$this->dispatch($this->gated('skip'), $items, [FlowStepReport::CONTEXT_KEY => $report]);

		$this->assertSame('1 in, 1 out, 0 unactioned', $report->take()['lines'][0]['message']);
	}//end testTheCountIsReportedAlsoWhenEveryItemMatches()

	public function testAStepWithoutAConditionRunsOnEveryItemAndReportsNothing(): void {
		$report = new FlowStepReport();
		$out = $this->dispatch(['id' => 'write', 'type' => 'test.node'], $this->items(), [FlowStepReport::CONTEXT_KEY => $report]);

		$this->assertCount(4, $this->seen);
		$this->assertCount(4, $out);
		$this->assertSame([], $report->take());
	}//end testAStepWithoutAConditionRunsOnEveryItemAndReportsNothing()

	public function testAConditionWithoutAModeFailsTheStepWithoutRunningTheNode(): void {
		$step = $this->gated('skip');
		unset($step['conditionMode']);

		try {
			$this->dispatch($step, $this->items());
			$this->fail('A condition without a mode must not run.');
		} catch (UnexpectedValueException $error) {
			$this->assertStringContainsString('conditionMode', $error->getMessage());
		}

		$this->assertNull($this->seen);
	}//end testAConditionWithoutAModeFailsTheStepWithoutRunningTheNode()

	public function testWhatIsWrongWithAConditionIsSaidInPlainWords(): void {
		$logic = ['==' => [['var' => 'json.status'], 'new']];

		$this->assertNull((new FlowStepConditionReader())->problemWith(step: ['type' => 'x.y']));
		$this->assertNull((new FlowStepConditionReader())->problemWith(step: ['condition' => $logic, 'conditionMode' => 'drop']));
		$this->assertStringContainsString('"skip"', (string)(new FlowStepConditionReader())->problemWith(step: ['condition' => $logic]));
		$this->assertStringContainsString('"skip"', (string)(new FlowStepConditionReader())->problemWith(step: ['condition' => $logic, 'conditionMode' => 'filter']));
		$this->assertStringContainsString('no condition', (string)(new FlowStepConditionReader())->problemWith(step: ['conditionMode' => 'skip']));
		$this->assertStringContainsString('fixed value', (string)(new FlowStepConditionReader())->problemWith(step: ['condition' => true, 'conditionMode' => 'skip']));
		$this->assertStringContainsString('not a valid', (string)(new FlowStepConditionReader())->problemWith(step: ['condition' => ['nope' => [1]], 'conditionMode' => 'skip']));
	}//end testWhatIsWrongWithAConditionIsSaidInPlainWords()
}//end class
