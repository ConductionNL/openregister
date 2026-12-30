<?php

/**
 * FlowRunService: the last-run write-back and the unattributed-refusal record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-or-flow-connectivity-and-last-run/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowLastRunRecorder;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\FlowUnattributed;
use OCA\OpenRegister\Service\Flow\FlowUnattributedRecorder;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A run that reaches a terminal state writes its outcome onto its flow; a
 * non-terminal run (queued, running, suspended) leaves the flow's last run
 * untouched. An unattributed refusal marks the flow in error and, only for a
 * schedule, disables it.
 *
 * Both records were split from the service (FlowLastRunRecorder and
 * FlowUnattributedRecorder); the tests drive them with the container a
 * service would be built with.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowLastRunRecorder::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowUnattributedRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunWalkServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowUnattributed::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class FlowRunServiceLastRunTest extends TestCase {

	/**
	 * @var FlowMapper&MockObject
	 */
	private $flowMapper;

	/**
	 * The service under test.
	 *
	 * @var FlowRunService
	 */
	private FlowRunService $service;

	/**
	 * The container the service was built with.
	 *
	 * @var ContainerInterface
	 */
	private ContainerInterface $container;

	/**
	 * A service whose container answers only the FlowMapper lookup.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->flowMapper = $this->createMock(FlowMapper::class);
		$container        = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($id === 'OCA\OpenRegister\Db\FlowMapper') {
					return $this->flowMapper;
				}

				throw new \RuntimeException('not available: ' . $id);
			}
		);

		$this->service = new FlowRunService(
			stores: new FlowRunStores(
				mapper: $this->createMock(FlowRunMapper::class),
				stateMapper: $this->createMock(FlowStateMapper::class)
			),
			walk: new FlowRunWalkServices(
				engine: $this->createMock(FlowEngine::class),
				registry: $this->createMock(FlowNodeRegistryInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			container: $container
		);
		$this->container = $container;
	}//end setUp()

	/**
	 * Record an unattributed refusal on its flow, through the service's own container.
	 *
	 * @param FlowUnattributed $refusal The refusal.
	 *
	 * @return void
	 */
	private function recordUnattributed(FlowUnattributed $refusal): void {
		(new FlowUnattributedRecorder(container: $this->container, logger: $this->createMock(LoggerInterface::class)))->record(refusal: $refusal);
	}//end recordUnattributed()

	/**
	 * Record a run's outcome on its flow, through the service's own container.
	 *
	 * @param FlowRun $run    The run.
	 * @param string  $status Its status.
	 *
	 * @return void
	 */
	private function recordLastRun(FlowRun $run, string $status): void {
		(new FlowLastRunRecorder(container: $this->container, logger: $this->createMock(LoggerInterface::class)))->record(run: $run, status: $status);
	}//end recordLastRun()

	/**
	 * A FlowRun in the given state.
	 *
	 * @param string $status The status.
	 * @param string $error  Its error, when any.
	 *
	 * @return FlowRun
	 */
	private static function flowRun(string $status, string $error = ''): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-77');
		$run->setFlowId('flow-9');
		$run->setStatus($status);
		if ($error !== '') {
			$run->setError($error);
		}

		return $run;
	}//end run()

	/**
	 * Every terminal status writes the run's outcome onto its flow.
	 *
	 * @return void
	 */
	public function testATerminalRunIsWrittenBackToItsFlow(): void {
		$statuses = [
			[FlowRun::STATUS_COMPLETED, ''],
			[FlowRun::STATUS_FAILED, 'node threw'],
			[FlowRun::STATUS_STOPPED, ''],
			[FlowRun::STATUS_DEAD_LETTER, 'retries exhausted'],
		];
		foreach ($statuses as [$status, $error]) {
			$flow = new Flow();
			$this->flowMapper = $this->createMock(FlowMapper::class);
			$this->setUpWith(flow: $flow);
			$this->flowMapper->expects($this->once())->method('findByUuid')->with('flow-9')->willReturn($flow);
			$this->flowMapper->expects($this->once())->method('update')->with($flow)->willReturnArgument(0);

			$this->recordLastRun(run: self::flowRun(status: $status, error: $error), status: $status);

			$this->assertSame('run-77', $flow->getLastRunUuid(), $status);
			$this->assertSame($status, $flow->getLastRunStatus(), $status);
			$expectedMessage = null;
			if ($error !== '') {
				$expectedMessage = $error;
			}

			$this->assertSame($expectedMessage, $flow->getLastRunMessage(), $status);
			$this->assertNotNull($flow->getLastRunAt(), $status);
		}
	}//end testATerminalRunIsWrittenBackToItsFlow()

	/**
	 * A queued, running or suspended run never touches the flow's last run.
	 *
	 * @return void
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-queued-run-does-not-overwrite-the-last-run
	 */
	public function testANonTerminalRunDoesNotOverwriteTheLastRun(): void {
		$this->flowMapper->expects($this->never())->method('findByUuid');
		$this->flowMapper->expects($this->never())->method('update');

		foreach ([FlowRun::STATUS_QUEUED, FlowRun::STATUS_RUNNING, FlowRun::STATUS_SUSPENDED] as $status) {
			$this->recordLastRun(run: self::flowRun(status: $status), status: $status);
		}
	}//end testANonTerminalRunDoesNotOverwriteTheLastRun()

	/**
	 * A blank flow id is left alone: there is nothing to write back to.
	 *
	 * @return void
	 */
	public function testABlankFlowIdWritesNothing(): void {
		$this->flowMapper->expects($this->never())->method('findByUuid');
		$run = self::flowRun(status: FlowRun::STATUS_COMPLETED);
		$run->setFlowId('  ');

		$this->recordLastRun(run: $run, status: FlowRun::STATUS_COMPLETED);
	}//end testABlankFlowIdWritesNothing()

	/**
	 * A write-back failure is swallowed: a terminal run still finishes.
	 *
	 * @return void
	 */
	public function testAFailedWriteBackIsSwallowed(): void {
		$this->flowMapper->method('findByUuid')->willThrowException(new \RuntimeException('gone'));

		$this->recordLastRun(run: self::flowRun(status: FlowRun::STATUS_COMPLETED), status: FlowRun::STATUS_COMPLETED);
		$this->addToAssertionCount(1);
	}//end testAFailedWriteBackIsSwallowed()

	/**
	 * A schedule refusal marks the flow in error and disables it, so a dead schedule stops retrying.
	 *
	 * @return void
	 */
	public function testAScheduleRefusalDisablesTheFlow(): void {
		$flow = new Flow();
		$flow->setEnabled(true);
		$this->flowMapper->method('findByUuid')->with('flow-9')->willReturn($flow);
		$this->flowMapper->expects($this->once())->method('update')->with($flow)->willReturnArgument(0);

		$this->recordUnattributed(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertSame(Flow::STATUS_ERROR, $flow->getStatus());
		$this->assertStringContainsString('named no acting identity', (string)$flow->getStatusMessage());
		$this->assertFalse((bool)$flow->getEnabled());
	}//end testAScheduleRefusalDisablesTheFlow()

	/**
	 * A positive control: a manual (non-schedule) refusal records the error but leaves the flow enabled.
	 *
	 * @return void
	 */
	public function testAManualRefusalLeavesTheFlowEnabled(): void {
		$flow = new Flow();
		$flow->setEnabled(true);
		$this->flowMapper->method('findByUuid')->willReturn($flow);
		$this->flowMapper->expects($this->once())->method('update')->willReturnArgument(0);

		$this->recordUnattributed(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'manual'));

		$this->assertSame(Flow::STATUS_ERROR, $flow->getStatus());
		$this->assertTrue((bool)$flow->getEnabled(), 'only a schedule stops itself; a manual run has somebody watching');
	}//end testAManualRefusalLeavesTheFlowEnabled()

	/**
	 * The flow's owner is told once, on the tick that switches the schedule off, with the flow and the reason.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 *
	 * @return void
	 */
	public function testAScheduleSwitchedOffTellsTheFlowOwner(): void {
		$flow = new Flow();
		$flow->setEnabled(true);
		$flow->setOwner('marloes');
		$flow->setName('Nightly export');
		$sent = $this->withNotifications(flow: $flow);

		$this->recordUnattributed(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertCount(1, $sent);
		$this->assertSame('marloes', $sent[0]['user']);
		$this->assertSame('flow_schedule_disabled', $sent[0]['subject']);
		$this->assertSame('flow-9', $sent[0]['parameters']['flowId']);
		$this->assertSame('Nightly export', $sent[0]['parameters']['flow']);
		$this->assertStringContainsString('named no acting identity', $sent[0]['parameters']['reason']);
		$this->assertSame(['flow', 'flow-9'], $sent[0]['object']);
	}//end testAScheduleSwitchedOffTellsTheFlowOwner()

	/**
	 * A flow without a name is called by its id in the notice.
	 *
	 * @return void
	 */
	public function testANamelessFlowIsCalledByItsIdInTheNotice(): void {
		$flow = new Flow();
		$flow->setEnabled(true);
		$flow->setOwner('marloes');
		$sent = $this->withNotifications(flow: $flow);

		$this->recordUnattributed(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertCount(1, $sent);
		$this->assertSame('flow-9', $sent[0]['parameters']['flow']);
	}//end testANamelessFlowIsCalledByItsIdInTheNotice()

	/**
	 * Nobody is told when there is nobody to tell, nothing was switched off, or the run was not a schedule.
	 *
	 * @return void
	 */
	public function testNoNoticeWithoutAnOwnerAnAlreadyDisabledFlowOrAManualRun(): void {
		$cases = [
			'no owner' => [null, true, 'schedule'],
			'already off' => ['marloes', false, 'schedule'],
			'manual run' => ['marloes', true, 'manual'],
		];
		foreach ($cases as $label => [$owner, $enabled, $trigger]) {
			$flow = new Flow();
			$flow->setEnabled($enabled);
			$flow->setOwner($owner);
			$sent = $this->withNotifications(flow: $flow);

			$this->recordUnattributed(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: $trigger));

			$this->assertCount(0, $sent, $label);
		}
	}//end testNoNoticeWithoutAnOwnerAnAlreadyDisabledFlowOrAManualRun()

	/**
	 * A notification that cannot be sent leaves the schedule switched off.
	 *
	 * @return void
	 */
	public function testAFailedNoticeStillSwitchesTheScheduleOff(): void {
		$flow = new Flow();
		$flow->setEnabled(true);
		$flow->setOwner('marloes');
		$this->flowMapper = $this->createMock(FlowMapper::class);
		$this->flowMapper->method('findByUuid')->willReturn($flow);
		$this->flowMapper->expects($this->once())->method('update')->willReturnArgument(0);
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willThrowException(new \RuntimeException('notifications app missing'));
		$this->setUpWith(flow: $flow, manager: $manager);

		$this->recordUnattributed(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertFalse((bool)$flow->getEnabled());
		$this->assertSame(Flow::STATUS_ERROR, $flow->getStatus());
	}//end testAFailedNoticeStillSwitchesTheScheduleOff()

	/**
	 * Wire a flow mapper answering $flow and a notification manager that records what it is asked to send.
	 *
	 * @param Flow $flow The flow the mapper finds.
	 *
	 * @return \ArrayObject<int, array<string, mixed>> The sent notifications, filled as they are sent.
	 */
	private function withNotifications(Flow $flow): \ArrayObject {
		$sent    = new \ArrayObject();
		$records = new \ArrayObject();
		$this->flowMapper = $this->createMock(FlowMapper::class);
		$this->flowMapper->method('findByUuid')->willReturn($flow);
		$this->flowMapper->method('update')->willReturnArgument(0);

		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function () use ($records): INotification {
				$record = new \ArrayObject();
				$notification = $this->createMock(INotification::class);
				foreach (['setApp', 'setDateTime'] as $setter) {
					$notification->method($setter)->willReturnSelf();
				}
				$notification->method('setUser')->willReturnCallback(
					static function (string $user) use ($notification, $record): INotification {
						$record['user'] = $user;
						return $notification;
					}
				);
				$notification->method('setObject')->willReturnCallback(
					static function (string $type, string $id) use ($notification, $record): INotification {
						$record['object'] = [$type, $id];
						return $notification;
					}
				);
				$notification->method('setSubject')->willReturnCallback(
					static function (string $subject, array $parameters = []) use ($notification, $record): INotification {
						$record['subject'] = $subject;
						$record['parameters'] = $parameters;
						return $notification;
					}
				);
				$records[spl_object_id($notification)] = $record;
				return $notification;
			}
		);
		$manager->method('notify')->willReturnCallback(
			static function (INotification $notification) use ($sent, $records): void {
				$sent[] = $records[spl_object_id($notification)]->getArrayCopy();
			}
		);
		$this->setUpWith(flow: $flow, manager: $manager);

		return $sent;
	}//end withNotifications()

	/**
	 * Rebuild the service with a fresh flow mapper mid-test.
	 *
	 * @param Flow                      $flow    Unused placeholder so the fresh mock is wired.
	 * @param INotificationManager|null $manager The notification manager the container answers, when any.
	 *
	 * @return void
	 */
	private function setUpWith(Flow $flow, ?INotificationManager $manager = null): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($manager): object {
				if ($id === 'OCA\OpenRegister\Db\FlowMapper') {
					return $this->flowMapper;
				}

				if ($id === INotificationManager::class && $manager !== null) {
					return $manager;
				}

				throw new \RuntimeException('not available: ' . $id);
			}
		);
		$this->service = new FlowRunService(
			stores: new FlowRunStores(
				mapper: $this->createMock(FlowRunMapper::class),
				stateMapper: $this->createMock(FlowStateMapper::class)
			),
			walk: new FlowRunWalkServices(
				engine: $this->createMock(FlowEngine::class),
				registry: $this->createMock(FlowNodeRegistryInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class),
			container: $container
		);
		$this->container = $container;
	}//end setUpWith()
}//end class
