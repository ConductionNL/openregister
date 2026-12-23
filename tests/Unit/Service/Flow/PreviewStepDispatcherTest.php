<?php

/**
 * A flow dry-run performs only the steps that declare they have no side
 * effect, and describes every other step instead of performing it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodePreview;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\Flow\IFlowStepContainer;
use OCA\OpenRegister\Service\Flow\PreviewStepDispatcher;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * A node that counts its runs.
 */
class DryRunCountingNode implements IFlowNode {
	public int $runs = 0;

	public function __construct(
		private readonly string $type,
	) {
	}

	public function getId(): string {
		return $this->type;
	}

	public function getDisplayName(): string {
		return 'Counting ' . $this->type;
	}

	public function getDescription(): string {
		return 'Counts.';
	}

	public function getIcon(): string {
		return '';
	}

	public function isAvailableForScope(int $scope): bool {
		return true;
	}

	public function validateConfig(array $config): void {
	}

	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$this->runs++;
		return array_map(
			static fn (array $item): array => FlowItems::item(json: array_merge((array)($item['json'] ?? []), ['touched' => true])),
			$items
		);
	}
}

/**
 * A node without side effects.
 */
class DryRunPureNode extends DryRunCountingNode implements IFlowSideEffectFree {
}

/**
 * A node that says what it would do.
 */
class DryRunPreviewingNode extends DryRunCountingNode implements IFlowNodePreview {
	public function preview(FlowNodeCall $call): array {
		$config = $call->config;
		return ['summary' => 'Would write', 'changes' => [['field' => 'status', 'value' => (string)($config['status'] ?? '')]]];
	}
}

/**
 * A node with side effects that refuses its configuration.
 */
class DryRunRefusingNode extends DryRunCountingNode {
	public function validateConfig(array $config): void {
		throw new UnexpectedValueException('An object-write step needs an operation.');
	}
}

/**
 * A node that runs its configured body steps through the dispatcher it is handed.
 */
class DryRunContainerNode extends DryRunCountingNode implements IFlowStepContainer {
	public function execute(FlowNodeCall $call): array {
		$this->runs++;
		$dispatcher = $call->context[FlowStepDispatcher::HANDED_CONTEXT_KEY];
		$items      = $call->items;
		foreach ((array)($call->config['body'] ?? []) as $step) {
			$items = $dispatcher->dispatch(step: $step, items: $items, context: $call->context);
		}

		return $items;
	}
}

/**
 * Tests for PreviewStepDispatcher.
 */
class PreviewStepDispatcherTest extends TestCase {
	/**
	 * A registry answering the given nodes by type.
	 *
	 * @param array<string, IFlowNode> $nodes The nodes.
	 *
	 * @return FlowNodeRegistry
	 */
	private function registry(array $nodes): FlowNodeRegistry {
		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturnCallback(static fn (string $type): IFlowNode => $nodes[$type]);
		return $registry;
	}

	public function testPerformsAStepWithoutSideEffects(): void {
		$pure = new DryRunPureNode('pure');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['pure' => $pure]));

		$out = $dispatcher->dispatch(step: ['id' => 'n1', 'type' => 'pure'], items: [FlowItems::item(json: ['a' => 1])], context: []);

		self::assertSame(1, $pure->runs);
		self::assertTrue($out[0]['json']['touched']);
		self::assertSame(['performed' => true, 'summary' => 'Counting pure'], $dispatcher->previews()['n1']);
	}

	public function testDescribesAStepWithSideEffectsAndDoesNotPerformIt(): void {
		$writer = new DryRunCountingNode('write');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['write' => $writer]));
		$items = [FlowItems::item(json: ['a' => 1])];

		$out = $dispatcher->dispatch(step: ['id' => 'n2', 'type' => 'write'], items: $items, context: []);

		self::assertSame(0, $writer->runs);
		self::assertSame($items, $out);
		self::assertSame(['performed' => false, 'summary' => 'Counting write would run'], $dispatcher->previews()['n2']);
	}

	public function testAsksANodeThatPreviewsWhatItWouldDo(): void {
		$node = new DryRunPreviewingNode('object-write');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['object-write' => $node]));

		$dispatcher->dispatch(step: ['id' => 'n3', 'type' => 'object-write', 'config' => ['status' => 'closed']], items: [], context: []);

		self::assertSame(0, $node->runs);
		self::assertSame(
			['performed' => false, 'summary' => 'Would write', 'changes' => [['field' => 'status', 'value' => 'closed']]],
			$dispatcher->previews()['n3']
		);
	}

	public function testFailsAStepTheRealRunWouldFail(): void {
		$node = new DryRunRefusingNode('object-write');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['object-write' => $node]));

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('An object-write step needs an operation.');

		$dispatcher->dispatch(step: ['id' => 'n4', 'type' => 'object-write'], items: [FlowItems::item(json: ['a' => 1])], context: []);
	}

	public function testPassesARoutingEdgeThrough(): void {
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry([]));
		$items = [FlowItems::item(json: ['a' => 1])];

		self::assertSame($items, $dispatcher->dispatch(step: ['id' => 'r'], items: $items, context: []));
		self::assertSame([], $dispatcher->previews());
	}

	/**
	 * #2070: a pinned step hands on its pinned records and is not run.
	 */
	public function testAPinnedStepHandsOnItsPinnedRecordsWithoutRunning(): void {
		$pure = new DryRunPureNode('pure');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['pure' => $pure]));

		$out = $dispatcher->dispatch(
			step: ['id' => 'fetch', 'type' => 'pure', 'pinnedOutput' => [['status' => 'open'], ['status' => 'closed']]],
			items: [FlowItems::item(json: ['a' => 1])],
			context: []
		);

		self::assertSame(0, $pure->runs);
		self::assertSame([FlowItems::item(json: ['status' => 'open']), FlowItems::item(json: ['status' => 'closed'])], $out);
		self::assertSame(
			['performed' => false, 'pinned' => true, 'summary' => 'Counting pure uses its pinned output (2 item(s))'],
			$dispatcher->previews()['fetch']
		);
	}

	/**
	 * #2070: a pin does not hide a configuration the real run refuses.
	 */
	public function testAPinnedStepStillFailsOnAConfigurationTheRealRunRefuses(): void {
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['object-write' => new DryRunRefusingNode('object-write')]));

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('An object-write step needs an operation.');

		$dispatcher->dispatch(step: ['id' => 'w', 'type' => 'object-write', 'pinnedOutput' => [['a' => 1]]], items: [], context: []);
	}

	/**
	 * #2070: an empty pin hands on no items, which a later step sees as an empty input.
	 */
	public function testAnEmptyPinHandsOnNoItems(): void {
		$writer = new DryRunCountingNode('write');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['write' => $writer]));

		self::assertSame([], $dispatcher->dispatch(step: ['id' => 'w', 'type' => 'write', 'pinnedOutput' => []], items: [FlowItems::item(json: ['a' => 1])], context: []));
		self::assertSame(0, $writer->runs);
	}
	/**
	 * A step that runs other steps is performed, and the steps it runs are dry too.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md#requirement-a-dry-run-runs-a-loops-body-without-effect
	 */
	public function testAContainerStepIsPerformedAndItsBodyStaysDry(): void {
		$loop   = new DryRunContainerNode('loop');
		$pure   = new DryRunPureNode('pure');
		$writer = new DryRunCountingNode('write');
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['loop' => $loop, 'pure' => $pure, 'write' => $writer]));
		$body       = [['id' => 'read', 'type' => 'pure'], ['id' => 'mark', 'type' => 'write']];

		$out = $dispatcher->dispatch(step: ['id' => 'repeat', 'type' => 'loop', 'config' => ['body' => $body]], items: [FlowItems::item(json: ['a' => 1])], context: []);

		self::assertSame([1, 1, 0], [$loop->runs, $pure->runs, $writer->runs]);
		self::assertTrue($out[0]['json']['touched']);
		self::assertSame(['performed' => true, 'summary' => 'Counting loop'], $dispatcher->previews()['repeat']);
		self::assertTrue($dispatcher->previews()['read']['performed']);
		self::assertFalse($dispatcher->previews()['mark']['performed']);
	}//end testAContainerStepIsPerformedAndItsBodyStaysDry()

	/**
	 * A performer that runs a performed step gets the dry-run dispatcher in its context.
	 *
	 * @spec openspec/specs/flow-iteration/spec.md#requirement-a-dry-run-runs-a-loops-body-without-effect
	 */
	public function testThePerformerIsHandedTheDryRunDispatcher(): void {
		$real = $this->createMock(FlowStepDispatcher::class);
		$seen = null;
		$real->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context) use (&$seen): array {
				$seen = ($context[FlowStepDispatcher::HANDED_CONTEXT_KEY] ?? null);
				return $items;
			}
		);
		$dispatcher = new PreviewStepDispatcher(registry: $this->registry(['loop' => new DryRunContainerNode('loop')]), performer: $real);

		$dispatcher->dispatch(step: ['id' => 'repeat', 'type' => 'loop'], items: [], context: ['runId' => 'r1']);

		self::assertSame($dispatcher, $seen);
	}//end testThePerformerIsHandedTheDryRunDispatcher()
}//end class
