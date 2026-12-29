<?php

/**
 * Tests for the dry run of a sync: reading steps are performed, writers simulated.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowReadOnly;
use OCA\OpenRegister\Service\Flow\IFlowWriteSimulation;
use OCA\OpenRegister\Service\Flow\PreviewStepDispatcher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/PreviewStepDispatcherTest.php';

/**
 * A node that reads a source.
 */
class DryRunReadingNode extends DryRunCountingNode implements IFlowReadOnly {
}

/**
 * A writer that says what it would do: an item with `exists` would be updated, any other created.
 */
class DryRunSimulatingWriter extends DryRunCountingNode implements IFlowWriteSimulation {
	public int $simulations = 0;

	public bool $refuse = false;

	public function simulate(FlowNodeCall $call): array {
		$this->simulations++;
		if ($this->refuse === true) {
			throw new RuntimeException('no acting identity');
		}

		return array_map(
			static function (array $item): array {
				$outcome = 'created';
				if (($item['json']['exists'] ?? false) === true) {
					$outcome = 'updated';
				}

				return FlowItems::item(json: $item['json'] + ['_write' => (new FlowWriteOutcomes())->record(outcome: $outcome)]);
			},
			$call->items
		);
	}
}

/**
 * A performer that records what it was handed.
 */
class DryRunRecordingPerformer implements FlowStepDispatcher {
	public array $steps = [];
	public array $handed = [];

	public function dispatch(array $step, array $items, array $context): array {
		$this->steps[] = (string)$step['id'];
		$this->handed[] = $step;
		return $items;
	}
}

class PreviewStepDispatcherSyncTest extends TestCase {
	private function registry(array $nodes): FlowNodeRegistry {
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturnCallback(static fn (string $type): IFlowNode => $nodes[$type]);
		return $registry;
	}

	public function testAReadOnlyStepIsPerformed(): void {
		$read = new DryRunReadingNode('read');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['read' => $read]));

		$out = $dispatcher->dispatch(step: ['id' => 'r', 'type' => 'read'], items: [FlowItems::item(json: ['a' => 1])], context: []);

		self::assertSame(1, $read->runs);
		self::assertTrue($out[0]['json']['touched']);
		self::assertTrue($dispatcher->previews()['r']['performed']);
	}

	public function testAPerformedStepGoesThroughTheRunsOwnDispatcher(): void {
		$performer = new DryRunRecordingPerformer();
		$read = new DryRunReadingNode('read');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['read' => $read, 'write' => new DryRunSimulatingWriter('write')]), performer: $performer);

		$dispatcher->dispatch(step: ['id' => 'r', 'type' => 'read'], items: [], context: []);
		$dispatcher->dispatch(step: ['id' => 'w', 'type' => 'write'], items: [], context: []);

		self::assertSame(['r'], $performer->steps, 'only the performed step reaches the real dispatcher');
		self::assertSame(0, $read->runs);
	}

	public function testThePerformerGetsTheStepExactlyAsTheEngineHandedIt(): void {
		$performer = new DryRunRecordingPerformer();
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['read' => new DryRunReadingNode('read')]), performer: $performer);
		$step = ['id' => 'r', 'type' => 'read', 'config' => ['field' => 'x'], 'label' => 'Read it'];

		$dispatcher->dispatch(step: $step, items: [], context: []);

		self::assertSame([$step], $performer->handed);
	}

	public function testAWriterIsSimulatedAndItsOutcomesReported(): void {
		$writer = new DryRunSimulatingWriter('write');
		$report = new FlowStepReport();
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['write' => $writer]));

		$out = $dispatcher->dispatch(
			step: ['id' => 'w', 'type' => 'write'],
			items: [FlowItems::item(json: ['exists' => true]), FlowItems::item(json: ['exists' => false])],
			context: [FlowStepReport::CONTEXT_KEY => $report]
		);

		self::assertSame(0, $writer->runs, 'a simulated writer is never executed');
		self::assertSame(['updated', 'created'], [$out[0]['json']['_write']['outcome'], $out[1]['json']['_write']['outcome']]);
		self::assertSame(1, $report->take()['outcomes']['created']);
		self::assertTrue($dispatcher->previews()['w']['simulated']);
		self::assertSame(1, $dispatcher->previews()['w']['outcomes']['updated']);
	}

	public function testAWriterThatCannotDecideIsDescribedInstead(): void {
		$writer = new DryRunSimulatingWriter('write');
		$writer->refuse = true;
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['write' => $writer]));
		$items = [FlowItems::item(json: ['a' => 1])];

		$out = $dispatcher->dispatch(step: ['id' => 'w', 'type' => 'write'], items: $items, context: []);

		self::assertSame($items, $out);
		self::assertFalse($dispatcher->previews()['w']['performed']);
		self::assertSame('no acting identity', $dispatcher->previews()['w']['notSimulated']);
	}

	/**
	 * A described step's run-log entry says it was not performed, so a stored dry run shows the pass-through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#scenario-a-passed-through-step-is-marked-not-performed
	 */
	public function testADescribedStepIsMarkedNotPerformedOnItsLogEntry(): void {
		$writer = new DryRunSimulatingWriter('write');
		$writer->refuse = true;
		$report = new FlowStepReport();
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['write' => $writer]));

		$dispatcher->dispatch(step: ['id' => 'w', 'type' => 'write'], items: [FlowItems::item(json: ['a' => 1])], context: [FlowStepReport::CONTEXT_KEY => $report]);

		self::assertFalse($report->take()['performed']);
	}

	/**
	 * What the writers inside a loop body would write is added to the loop step, over every pass.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
	 */
	public function testWritersInsideALoopBodyAreCountedOnTheLoopStep(): void {
		$nodes      = ['loop' => new DryRunContainerNode('loop'), 'write' => new DryRunSimulatingWriter('write')];
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(nodes: $nodes));
		$body       = [['id' => 'inside', 'type' => 'write']];
		$items      = [FlowItems::item(json: ['exists' => true]), FlowItems::item(json: ['exists' => false])];

		// Two passes of the loop, each writing one updated and one created item.
		$dispatcher->dispatch(step: ['id' => 'repeat', 'type' => 'loop', 'config' => ['body' => $body]], items: $items, context: []);
		$dispatcher->dispatch(step: ['id' => 'repeat', 'type' => 'loop', 'config' => ['body' => $body]], items: $items, context: []);
		$dispatcher->dispatch(step: ['id' => 'top', 'type' => 'write'], items: $items, context: []);

		self::assertCount(2, $dispatcher->previews()['repeat']['nested']);
		self::assertArrayNotHasKey(key: 'nested', array: $dispatcher->previews()['top'], message: 'a top-level writer is not nested');

		$log    = [['transition' => 'repeat', 'type' => 'loop'], ['transition' => 'top', 'type' => 'write']];
		$answer = (new FlowRunOutcomeSummary())->dryRunAnswer(log: $log, previews: $dispatcher->previews());

		self::assertSame(expected: ['repeat', 'top'], actual: array_keys($answer['summary']['steps']));
		self::assertSame(expected: 2, actual: $answer['summary']['steps']['repeat']['outcomes']['created']);
		self::assertSame(expected: 2, actual: $answer['summary']['steps']['repeat']['outcomes']['updated']);
		self::assertSame(expected: 1, actual: $answer['summary']['steps']['top']['outcomes']['created']);
		self::assertSame(expected: 3, actual: $answer['summary']['outcomes']['created']);
		self::assertSame(expected: 3, actual: $answer['summary']['outcomes']['updated']);
	}//end testWritersInsideALoopBodyAreCountedOnTheLoopStep()
}
