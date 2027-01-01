<?php

/**
 * FlowDeadEndGate: a flow with a dead-end step is refused before it is queued, and the refusal is recorded on the flow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowDeadEnd;
use OCA\OpenRegister\Service\Flow\FlowDeadEndGate;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEnd::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndGate::class)]
class FlowDeadEndGateTest extends TestCase {

	/**
	 * The flow mapper the gate loads and updates the flow through.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $mapper;

	/**
	 * The preflight that finds dead ends.
	 *
	 * @var FlowNodePreflight&MockObject
	 */
	private FlowNodePreflight&MockObject $preflight;

	/**
	 * The gate's logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The stored flow.
	 *
	 * @var Flow
	 */
	private Flow $flow;

	protected function setUp(): void {
		$this->mapper    = $this->createMock(FlowMapperInterface::class);
		$this->preflight = $this->createMock(FlowNodePreflight::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->flow      = new Flow();
		$this->flow->setStatus(Flow::STATUS_OK);
	}

	private function gate(): FlowDeadEndGate {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[FlowMapperInterface::class, $this->mapper],
				['OCA\OpenRegister\Service\Flow\FlowNodePreflight', $this->preflight],
			]
		);

		return new FlowDeadEndGate(container: $container, logger: $this->logger);
	}

	/**
	 * Let the preflight report these steps as dead ends, next to a warning of another kind.
	 *
	 * @param list<string> $steps The dead-end step ids.
	 *
	 * @return void
	 */
	private function deadEndsAre(array $steps): void {
		$warnings = [['step' => 'slow', 'reason' => 'something-else']];
		foreach ($steps as $step) {
			$warnings[] = ['step' => $step, 'reason' => FlowNodePreflight::REASON_DEAD_END];
		}

		$this->preflight->method('inspect')->willReturn(['warnings' => $warnings]);
	}

	public function testAGraphWithADeadEndIsRefusedLoggedAndRecordedOnTheFlow(): void {
		$this->mapper->method('findByUuid')->with('flow-1')->willReturn($this->flow);
		$this->deadEndsAre(['n2', 'n5']);
		$this->mapper->expects($this->once())->method('update')->with($this->flow);
		$this->logger->expects($this->once())->method('warning')->with(
			'[FlowRunVersionPin] Refused to queue a flow with a dead end',
			$this->callback(static fn (array $context): bool => $context['flow'] === 'flow-1' && $context['nodes'] === ['n2', 'n5'])
		);

		try {
			$this->gate()->refuse(flowId: 'flow-1', graph: ['nodes' => [['id' => 'n1']], 'edges' => []]);
			$this->fail('A dead end must refuse queueing.');
		} catch (FlowDeadEnd $refusal) {
			$this->assertSame(['n2', 'n5'], $refusal->getNodeIds());
		}

		$this->assertSame(Flow::STATUS_ERROR, $this->flow->getStatus());
		$this->assertNotNull($this->flow->getStatusMessage());
	}

	public function testAGraphWithoutADeadEndQueuesAndClearsAnEarlierRefusal(): void {
		$this->flow->setStatus(Flow::STATUS_ERROR);
		$this->flow->setStatusMessage('dead end at n2');
		$this->mapper->method('findByUuid')->willReturn($this->flow);
		$this->deadEndsAre([]);
		$this->mapper->expects($this->once())->method('update')->with($this->flow);
		$this->logger->expects($this->never())->method('warning');

		$this->gate()->refuse(flowId: 'flow-1', graph: ['nodes' => [], 'edges' => []]);

		$this->assertSame(Flow::STATUS_OK, $this->flow->getStatus());
		$this->assertNull($this->flow->getStatusMessage());
	}

	public function testAHealthyFlowWithoutAnEarlierRefusalIsNotWritten(): void {
		$this->mapper->method('findByUuid')->willReturn($this->flow);
		$this->deadEndsAre([]);
		$this->mapper->expects($this->never())->method('update');

		$this->gate()->refuse(flowId: 'flow-1', graph: ['nodes' => [], 'edges' => []]);

		$this->assertSame(Flow::STATUS_OK, $this->flow->getStatus());
	}

	public function testAMissingVersionGraphIsNotJudged(): void {
		$this->mapper->expects($this->never())->method('findByUuid');
		$this->preflight->expects($this->never())->method('inspect');

		$this->gate()->refuse(flowId: 'flow-1', graph: null);
	}

	public function testAFlowThatCannotBeLoadedIsNotBlamedForADeadEnd(): void {
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('no flow'));
		$this->preflight->expects($this->never())->method('inspect');
		$this->mapper->expects($this->never())->method('update');

		$this->gate()->refuse(flowId: 'gone', graph: ['nodes' => [], 'edges' => []]);
		$this->gate()->refuseInDraft(flowId: 'gone');

		$this->addToAssertionCount(1);
	}

	public function testADraftIsJudgedOnItsOwnStoredGraph(): void {
		$this->flow->setNodes([['id' => 'n1'], ['id' => 'n2']]);
		$this->flow->setEdges([['source' => 'n1', 'target' => 'n2']]);
		$this->mapper->method('findByUuid')->willReturn($this->flow);
		$this->preflight->expects($this->once())->method('inspect')
			->with(['nodes' => [['id' => 'n1'], ['id' => 'n2']], 'edges' => [['source' => 'n1', 'target' => 'n2']]])
			->willReturn(['warnings' => [['step' => 'n2', 'reason' => FlowNodePreflight::REASON_DEAD_END]]]);

		$this->expectException(FlowDeadEnd::class);

		$this->gate()->refuseInDraft(flowId: 'flow-1');
	}

	public function testADraftWithoutStoredStepsIsJudgedAsAnEmptyGraph(): void {
		$this->mapper->method('findByUuid')->willReturn($this->flow);
		$this->preflight->expects($this->once())->method('inspect')->with(['nodes' => [], 'edges' => []])->willReturn([]);

		$this->gate()->refuseInDraft(flowId: 'flow-1');
	}
}
