<?php

/**
 * The repeat node is the engine's `while`, and nothing had ever asserted it.
 *
 * `openregister.iterate` is registered, dispatched and documented — and until
 * now carried no test at all, while its sibling `LoopNode` (which only batches)
 * had one. That asymmetry matters because the two are easy to confuse by name:
 * the one with tests is not the one that loops.
 *
 * What is pinned here is the contract a flow author depends on:
 *   * the body runs once per iteration, in order;
 *   * the loop stops the moment the source returns nothing — the single
 *     termination rule, which is what makes pagination fall out for free;
 *   * `context['iteration']` carries the index, so a source can ask for the
 *     next page;
 *   * `maxIterations` bounds it, and `onLimit` decides whether overrunning is
 *     a failure or a quiet stop. That pair is the difference between a `while`
 *     and a `for`, expressed in one node.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\IterateNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\IterateNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\IterationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation::class)]
final class IterateNodeRepeatTest extends TestCase {

	/**
	 * Build the node with a dispatcher whose behaviour each test defines.
	 *
	 * @param callable $dispatch Receives (step, items, context) and returns items.
	 *
	 * @return IterateNode The node under test.
	 */
	private function nodeWith(callable $dispatch): IterateNode {
		$dispatcher = $this->getMockBuilder(FlowStepDispatcher::class)
			->disableOriginalConstructor()
			->onlyMethods(['dispatch'])
			->getMock();
		$dispatcher->method('dispatch')->willReturnCallback(
			static fn (array $step, array $items, array $context): array => $dispatch($step, $items, $context)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($dispatcher);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new IterateNode(presentation: new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)), container: $container);
	}

	/**
	 * The source dries up and the loop stops there — the one termination rule.
	 *
	 * @return void
	 */
	public function testItStopsWhenTheSourceProducesNothing(): void {
		$sourceCalls = 0;
		$bodyCalls = 0;

		$node = $this->nodeWith(function (array $step, array $items, array $context) use (&$sourceCalls, &$bodyCalls): array {
			if (($step['id'] ?? '') === 'source') {
				$sourceCalls++;
				// Three pages, then empty — exactly what a page past the end is.
				return $sourceCalls <= 3 ? [FlowItems::item(json: ['page' => $sourceCalls])] : [];
			}

			$bodyCalls++;
			return $items;
		});

		$out = $node->execute(new FlowNodeCall(
			items: [],
			config: [
				'source' => ['id' => 'source', 'type' => 'openconnector.source-call'],
				'body' => [['id' => 'body', 'type' => 'openregister.set-fields']],
			],
			context: []
		));

		$this->assertSame(4, $sourceCalls, 'the source is asked once more than it produced, and the empty answer ends it');
		$this->assertSame(3, $bodyCalls, 'the body runs once per productive iteration and not on the empty one');
		$this->assertCount(3, $out, 'every iteration contributes its items to the result');
	}

	/**
	 * The iteration index is in scope, which is how a source pages.
	 *
	 * @return void
	 */
	public function testTheIterationIndexIsVisibleToTheSource(): void {
		$seen = [];

		$node = $this->nodeWith(function (array $step, array $items, array $context) use (&$seen): array {
			if (($step['id'] ?? '') === 'source') {
				$seen[] = [$context['iteration']['index'] ?? null, $context['iteration']['first'] ?? null];
				return count($seen) <= 2 ? [FlowItems::item(json: [])] : [];
			}

			return $items;
		});

		$node->execute(new FlowNodeCall(
			items: [],
			config: ['source' => ['id' => 'source'], 'body' => [['id' => 'body']]],
			context: []
		));

		$this->assertSame([[0, true], [1, false], [2, false]], $seen);
	}

	/**
	 * A source that never runs out is a FAILURE by default — the loop refuses
	 * to return a half-answer as though it were the whole one.
	 *
	 * @return void
	 */
	public function testAnEndlessSourceOverrunsAndFails(): void {
		$node = $this->nodeWith(
			static fn (array $step, array $items, array $context): array => [FlowItems::item(json: [])]
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/did not finish within 3 iterations/');

		$node->execute(new FlowNodeCall(
			items: [],
			config: ['source' => ['id' => 's'], 'body' => [['id' => 'b']], 'maxIterations' => 3],
			context: []
		));
	}

	/**
	 * `onLimit: stop` turns the same node into a bounded `for`: run at most N,
	 * keep what you got, do not call it an error.
	 *
	 * @return void
	 */
	public function testOnLimitStopMakesItABoundedFor(): void {
		$node = $this->nodeWith(
			static fn (array $step, array $items, array $context): array => [FlowItems::item(json: ['i' => $context['iteration']['index']])]
		);

		$out = $node->execute(new FlowNodeCall(
			items: [],
			config: ['source' => ['id' => 's'], 'body' => [['id' => 'b']], 'maxIterations' => 4, 'onLimit' => 'stop'],
			context: []
		));

		$this->assertCount(4, $out, 'exactly maxIterations iterations ran, and none of them failed the run');
	}

	/**
	 * Body steps run in declared order, each fed the previous one's output.
	 *
	 * @return void
	 */
	public function testBodyStepsChainInOrder(): void {
		$order = [];

		$node = $this->nodeWith(function (array $step, array $items, array $context) use (&$order): array {
			$id = (string)($step['id'] ?? '');
			if ($id === 'source') {
				return empty($order) === true ? [FlowItems::item(json: [])] : [];
			}

			$order[] = $id;
			return $items;
		});

		$node->execute(new FlowNodeCall(
			items: [],
			config: [
				'source' => ['id' => 'source'],
				'body' => [['id' => 'first'], ['id' => 'second'], ['id' => 'third']],
			],
			context: []
		));

		$this->assertSame(['first', 'second', 'third'], $order);
	}

	/**
	 * A dispatcher the dry-run hands over runs the source and the body; the container's is not asked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-iteration/spec.md#requirement-a-dry-run-runs-a-loops-body-without-effect
	 */
	public function testAHandedDispatcherRunsTheLoop(): void {
		$node = $this->nodeWith(function (): array {
			throw new RuntimeException('the container dispatcher must not run in a dry run');
		});
		$handed = $this->createMock(FlowStepDispatcher::class);
		$calls  = [];
		$handed->method('dispatch')->willReturnCallback(
			static function (array $step, array $items, array $context) use (&$calls): array {
				$calls[] = $step['id'];
				return count($calls) === 1 ? [FlowItems::item(json: ['page' => 1])] : ($step['id'] === 'source' ? [] : $items);
			}
		);

		$out = $node->execute(new FlowNodeCall(
			items: [],
			config: [
				'source' => ['id' => 'source', 'type' => 'openconnector.source-call'],
				'body' => [['id' => 'body', 'type' => 'openregister.object-write']],
			],
			context: [FlowStepDispatcher::HANDED_CONTEXT_KEY => $handed]
		));

		$this->assertSame(['source', 'body', 'source'], $calls);
		$this->assertCount(1, $out);
	}
}//end class
