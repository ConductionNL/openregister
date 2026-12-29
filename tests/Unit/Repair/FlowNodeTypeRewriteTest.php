<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Repair\FlowNodeTypeRewrite;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Stored flow nodes with a renamed type id get their current id, one flow at a time.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Repair\FlowNodeTypeRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class FlowNodeTypeRewriteTest extends TestCase {

	public function testRenamedNodesAreRewrittenAndTheFlowSaved(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->once())->method('update');
		$info   = [];
		$output = $this->infoOutput($info);
		$flow   = $this->flow(
			[
				['id' => 'a', 'type' => 'openregister.loop', 'config' => ['size' => 5]],
				['id' => 'b', 'type' => 'openregister.batch'],
				'not a node',
				['id' => 'c'],
			]
		);

		$rewrite = new FlowNodeTypeRewrite($mapper, $output);
		$rewrite->rewriteFlow($flow);
		$rewrite->report();

		$nodes = $flow->getNodes();
		$this->assertSame(['id' => 'a', 'type' => 'openregister.batch', 'config' => ['size' => 5]], $nodes[0]);
		$this->assertSame(['id' => 'b', 'type' => 'openregister.batch'], $nodes[1]);
		$this->assertSame('not a node', $nodes[2]);
		$this->assertSame(['id' => 'c'], $nodes[3]);
		$this->assertStringStartsWith('OpenRegister: rewrote 1 node(s) across 1 flow(s) of 1 to their current type ids (', $info[0]);
		$this->assertStringContainsString('openregister.loop → openregister.batch', $info[0]);
	}

	public function testEveryRenamedPairIsRewrittenAndListed(): void {
		$renamed = FlowNodeRegistryInterface::RENAMED_TYPES;
		$nodes   = array_map(static fn (string $old): array => ['type' => $old], array_keys($renamed));
		$info    = [];
		$flow    = $this->flow($nodes);

		$rewrite = new FlowNodeTypeRewrite($this->createMock(FlowMapperInterface::class), $this->infoOutput($info));
		$rewrite->rewriteFlow($flow);
		$rewrite->report();

		$this->assertSame(array_values($renamed), array_column($flow->getNodes(), 'type'));
		$pairs = implode(', ', array_map(static fn (string $o, string $n): string => "$o → $n", array_keys($renamed), $renamed));
		$this->assertSame(
			sprintf('OpenRegister: rewrote %d node(s) across 1 flow(s) of 1 to their current type ids (%s).', count($renamed), $pairs),
			$info[0]
		);
	}

	public function testAFlowWithNothingRenamedIsNotSaved(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$info   = [];

		$rewrite = new FlowNodeTypeRewrite($mapper, $this->infoOutput($info));
		$rewrite->rewriteFlow($this->flow([['type' => 'openregister.batch'], ['type' => '']]));
		$rewrite->rewriteFlow($this->flow(null));
		$rewrite->report();

		$this->assertSame(['OpenRegister: 2 flow(s) checked, no renamed node types stored.'], $info);
	}

	public function testAFailedSaveIsWarnedAndNotCounted(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('update')->willReturnCallback(static function (Flow $flow) {
			if ($flow->getUuid() === 'broken') {
				throw new RuntimeException('disk full');
			}

			return $flow;
		});
		$info     = [];
		$warnings = [];
		$output   = $this->infoOutput($info);
		$output->method('warning')->willReturnCallback(static function (string $line) use (&$warnings): void {
			$warnings[] = $line;
		});

		$rewrite = new FlowNodeTypeRewrite($mapper, $output);
		$rewrite->rewriteFlow($this->flow([['type' => 'openregister.loop']], 'broken'));
		$rewrite->rewriteFlow($this->flow([['type' => 'openregister.loop'], ['type' => 'openregister.loop']], 'fine'));
		$rewrite->report();

		$this->assertSame(['OpenRegister: could not rewrite node types on flow "broken": disk full'], $warnings);
		$this->assertStringStartsWith('OpenRegister: rewrote 2 node(s) across 1 flow(s) of 2 ', $info[0]);
	}

	/**
	 * An output double collecting info lines.
	 *
	 * @param array<int, string> $info Collected lines.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject The output double.
	 */
	private function infoOutput(array &$info): \PHPUnit\Framework\MockObject\MockObject {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$info): void {
			$info[] = $line;
		});
		return $output;
	}

	/**
	 * A flow with the given nodes.
	 *
	 * @param array<int, mixed>|null $nodes The nodes.
	 * @param string                 $uuid  The uuid.
	 *
	 * @return Flow The flow.
	 */
	private function flow(?array $nodes, string $uuid = 'flow-1'): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setNodes($nodes);
		return $flow;
	}
}
