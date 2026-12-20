<?php

/**
 * FlowRunService edges no other test entered.
 *
 * A run pinned to a version that cannot be resolved fails and says so, from a
 * whole-flow pass and from a single-node run alike, without walking any graph
 * and without moving to another version. The runtime budget comes from the
 * flow's own limit (never below zero), else from the instance setting.
 * Whether a flow has an active run is the mapper's answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/flow-stale-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/** A node that records every call and the guard it was handed. */
class GuardCapturingNode implements IFlowNode {
	/** @var array<int, FlowRunGuard|null> */
	public array $guards = [];

	public function getId(): string {
		return 'test.capture-guard';
	}

	public function getDisplayName(): string {
		return 'Capture guard';
	}

	public function getDescription(): string {
		return 'Records the guard.';
	}

	public function getIcon(): string {
		return 'i.svg';
	}

	public function isAvailableForScope(int $scope): bool {
		return true;
	}

	public function validateConfig(array $config): void {
	}

	public function execute(FlowNodeCall $call): array {
		$guard          = ($call->context[FlowRunGuard::CONTEXT_KEY] ?? null);
		$this->guards[] = ($guard instanceof FlowRunGuard) ? $guard : null;

		return $call->items;
	}
}

final class FlowRunServiceEdgesTest extends TestCase {
	use PublishedVersionDouble;

	private FlowRunMapper&MockObject $mapper;

	private GuardCapturingNode $node;

	private FlowNodeRegistry $registry;

	private ContainerInterface $container;

	protected function setUp(): void {
		$this->mapper = $this->createMock(FlowRunMapper::class);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->method('update')->willReturnArgument(0);

		$this->node = new GuardCapturingNode();
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				if ($event instanceof RegisterFlowNodesEvent) {
					$event->registerNode($this->node);
				}
			}
		);
		$this->registry = new FlowNodeRegistry($dispatcher, $this->createMock(LoggerInterface::class));

		$versions = $this->publishedVersionMapper();
		$pin      = $this->pinReturning();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($versions, $pin): object {
				if ($id === FlowVersionMapperInterface::class) {
					return $versions;
				}

				if ($id === FlowDefinitionPin::class) {
					return $pin;
				}

				throw new \RuntimeException('not available');
			}
		);
		$this->container = $container;
	}//end setUp()

	private function service(?IAppConfig $appConfig = null): FlowRunService {
		return new FlowRunService(
			stores: new FlowRunStores(mapper: $this->mapper, stateMapper: $this->createMock(FlowStateMapper::class)),
			walk: new FlowRunWalkServices(
				engine: new FlowEngine(new FlowDefinitionBuilder(), $this->createMock(LoggerInterface::class)),
				registry: $this->registry,
				appConfig: $appConfig
			),
			logger: $this->createMock(LoggerInterface::class),
			container: $this->container
		);
	}//end service()

	private function flow(array $limits = []): array {
		$flow = ['id' => 'f1', 'nodes' => [['id' => 'hop', 'type' => 'test.capture-guard']], 'edges' => []];
		if ($limits !== []) {
			$flow['limits'] = $limits;
		}

		return $flow;
	}//end flow()

	private function budgetOf(FlowRunGuard $guard): int {
		$clock = (new ReflectionProperty(FlowRunGuard::class, 'clock'))->getValue($guard);

		return $clock->budget;
	}//end budgetOf()

	/**
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-the-pinned-version-was-deleted
	 *
	 * @return void
	 */
	public function testAPassPinnedToAVersionThatCannotBeResolvedFailsWithoutWalking(): void {
		$service = $this->service();
		$run     = $service->queueRun(flowId: 'f1', options: new FlowRunQueueOptions(user: 'alice'));
		$this->assertSame(1, (int)$run->getFlowVersion(), 'queued on the published version');
		$run->setFlowVersion(7);

		$run = $service->executePass(pass: new FlowRunPass(run: $run, flow: $this->flow(), subject: new \stdClass()), origin: new FlowRunOrigin());

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertSame(
			'Version 7 of flow "f1" could not be resolved, so this run cannot continue. It has NOT been moved to another version.',
			$run->getError()
		);
		$this->assertSame(7, (int)$run->getFlowVersion(), 'the pin is not moved');
		$this->assertSame([], $this->node->guards, 'no node ran');
	}//end testAPassPinnedToAVersionThatCannotBeResolvedFailsWithoutWalking()

	public function testASingleNodeRunPinnedToAnUnresolvableVersionFailsAsWell(): void {
		$service = $this->service();
		$run     = $service->queueRun(flowId: 'f1', options: new FlowRunQueueOptions(user: 'alice'));
		$run->setFlowVersion(7);

		$run = $service->runNode(pass: new FlowRunPass(run: $run, flow: $this->flow(), subject: new \stdClass()));

		$this->assertSame(FlowRun::STATUS_FAILED, $run->getStatus());
		$this->assertStringStartsWith('Version 7 of flow "f1" could not be resolved', (string)$run->getError());
		$this->assertSame([], $this->node->guards);
	}//end testASingleNodeRunPinnedToAnUnresolvableVersionFailsAsWell()

	public function testTheFlowsOwnLimitSetsTheBudgetAndNeverGoesBelowZero(): void {
		$service = $this->service();

		$run = $service->queueRun(flowId: 'f1', options: new FlowRunQueueOptions(user: 'alice'));
		$service->executePass(pass: new FlowRunPass(run: $run, flow: $this->flow(['maxRuntimeMinutes' => 3]), subject: new \stdClass()), origin: new FlowRunOrigin());
		$run = $service->queueRun(flowId: 'f1', options: new FlowRunQueueOptions(user: 'alice'));
		$service->executePass(pass: new FlowRunPass(run: $run, flow: $this->flow(['maxRuntimeMinutes' => -5]), subject: new \stdClass()), origin: new FlowRunOrigin());

		$this->assertCount(2, $this->node->guards);
		$this->assertSame(180, $this->budgetOf($this->node->guards[0]));
		$this->assertSame(0, $this->budgetOf($this->node->guards[1]), 'a negative limit disables the ceiling rather than expiring at once');
	}//end testTheFlowsOwnLimitSetsTheBudgetAndNeverGoesBelowZero()

	public function testWithoutAFlowLimitTheInstanceSettingSetsTheBudget(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('getValueString')
			->with('openregister', 'flow_max_runtime_minutes', '60')
			->willReturn('7');
		$service = $this->service(appConfig: $appConfig);

		$run = $service->queueRun(flowId: 'f1', options: new FlowRunQueueOptions(user: 'alice'));
		$service->executePass(pass: new FlowRunPass(run: $run, flow: $this->flow(), subject: new \stdClass()), origin: new FlowRunOrigin());

		$this->assertSame(420, $this->budgetOf($this->node->guards[0]));
	}//end testWithoutAFlowLimitTheInstanceSettingSetsTheBudget()

	public function testWhetherAFlowHasAnActiveRunIsTheMappersAnswer(): void {
		$this->mapper->method('hasActiveRun')->willReturnCallback(static fn (string $flowId): bool => $flowId === 'busy');

		$this->assertTrue($this->service()->hasActiveRun(flowId: 'busy'));
		$this->assertFalse($this->service()->hasActiveRun(flowId: 'idle'));
	}//end testWhetherAFlowHasAnActiveRunIsTheMappersAnswer()
}//end class
