<?php

/**
 * FlowUnattributedRecorder: the flow-side record of an unattributed refusal.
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
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Notification\FlowSubjectRenderer;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowUnattributed;
use OCA\OpenRegister\Service\Flow\FlowUnattributedRecorder;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowUnattributedRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowUnattributed::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
final class FlowUnattributedRecorderTest extends TestCase {

	/**
	 * The subjects and parameters sent, in order.
	 *
	 * @var array<int, array{user: string, subject: string, parameters: array<string, mixed>}>
	 */
	private array $sent = [];

	/**
	 * A recorder whose container answers the given mapper and notification manager.
	 *
	 * @param FlowMapper                $mapper  The flow mapper.
	 * @param INotificationManager|null $manager The notification manager, or null when it is not available.
	 * @param LoggerInterface|null      $logger  The logger, or a silent one.
	 *
	 * @return FlowUnattributedRecorder The recorder.
	 */
	private function recorder(FlowMapper $mapper, ?INotificationManager $manager, ?LoggerInterface $logger = null): FlowUnattributedRecorder {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($mapper, $manager): object {
				if ($id === 'OCA\OpenRegister\Db\FlowMapper') {
					return $mapper;
				}

				if ($id === INotificationManager::class && $manager !== null) {
					return $manager;
				}

				throw new \RuntimeException('not available: ' . $id);
			}
		);

		return new FlowUnattributedRecorder(container: $container, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end recorder()

	/**
	 * A mapper that finds the given flow and writes it back.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return FlowMapper The mapper.
	 */
	private function mapperFinding(Flow $flow): FlowMapper {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->with('flow-9')->willReturn($flow);
		$mapper->method('update')->willReturnArgument(0);

		return $mapper;
	}//end mapperFinding()

	/**
	 * A notification manager that records what it is asked to send.
	 *
	 * @return INotificationManager The manager.
	 */
	private function recordingManager(): INotificationManager {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function (): INotification {
				$notification = $this->createMock(INotification::class);
				$state        = new \ArrayObject();
				foreach (['setApp', 'setDateTime', 'setObject'] as $setter) {
					$notification->method($setter)->willReturnSelf();
				}

				$notification->method('setUser')->willReturnCallback(
					static function (string $user) use ($notification, $state): INotification {
						$state['user'] = $user;
						return $notification;
					}
				);
				$notification->method('setSubject')->willReturnCallback(
					static function (string $subject, array $parameters = []) use ($notification, $state): INotification {
						$state['subject']    = $subject;
						$state['parameters'] = $parameters;
						return $notification;
					}
				);
				$notification->method('getUser')->willReturnCallback(static fn (): string => (string) $state['user']);
				$notification->method('getSubject')->willReturnCallback(static fn (): string => (string) $state['subject']);
				$notification->method('getSubjectParameters')->willReturnCallback(static fn (): array => $state['parameters']);

				return $notification;
			}
		);
		$manager->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				$this->sent[] = [
					'user'       => $notification->getUser(),
					'subject'    => $notification->getSubject(),
					'parameters' => $notification->getSubjectParameters(),
				];
			}
		);

		return $manager;
	}//end recordingManager()

	/**
	 * A live schedule with an owner.
	 *
	 * @param string $name The flow's name.
	 *
	 * @return Flow The flow.
	 */
	private static function liveSchedule(string $name = 'Nightly export'): Flow {
		$flow = new Flow();
		$flow->setEnabled(true);
		$flow->setOwner('marloes');
		$flow->setName($name);

		return $flow;
	}//end liveSchedule()

	/**
	 * A schedule refusal puts the flow in error, switches it off and tells its owner once.
	 *
	 * @return void
	 */
	public function testAScheduleRefusalSwitchesTheFlowOffAndTellsTheOwner(): void {
		$flow = self::liveSchedule();

		$this->recorder(mapper: $this->mapperFinding($flow), manager: $this->recordingManager())
			->record(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertSame(Flow::STATUS_ERROR, $flow->getStatus());
		$this->assertStringContainsString('named no acting identity', (string) $flow->getStatusMessage());
		$this->assertFalse((bool) $flow->getEnabled());
		$this->assertCount(1, $this->sent);
		$this->assertSame('marloes', $this->sent[0]['user']);
		$this->assertSame(FlowUnattributedRecorder::SUBJECT_SCHEDULE_DISABLED, $this->sent[0]['subject']);
		$this->assertSame('flow-9', $this->sent[0]['parameters']['flowId']);
		$this->assertSame('Nightly export', $this->sent[0]['parameters']['flow']);
		$this->assertSame((string) $flow->getStatusMessage(), $this->sent[0]['parameters']['reason']);
	}//end testAScheduleRefusalSwitchesTheFlowOffAndTellsTheOwner()

	/**
	 * A nameless flow is called by its id in the notice.
	 *
	 * @return void
	 */
	public function testANamelessFlowIsCalledByItsId(): void {
		$this->recorder(mapper: $this->mapperFinding(self::liveSchedule(name: '')), manager: $this->recordingManager())
			->record(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertSame('flow-9', $this->sent[0]['parameters']['flow']);
	}//end testANamelessFlowIsCalledByItsId()

	/**
	 * A manual refusal records the error, leaves the flow on and tells nobody.
	 *
	 * @return void
	 */
	public function testAManualRefusalLeavesTheFlowOnAndSendsNothing(): void {
		$flow = self::liveSchedule();

		$this->recorder(mapper: $this->mapperFinding($flow), manager: $this->recordingManager())
			->record(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'manual'));

		$this->assertSame(Flow::STATUS_ERROR, $flow->getStatus());
		$this->assertTrue((bool) $flow->getEnabled());
		$this->assertSame([], $this->sent);
	}//end testAManualRefusalLeavesTheFlowOnAndSendsNothing()

	/**
	 * A flow without an owner, or one already switched off, sends nothing.
	 *
	 * @return void
	 */
	public function testNoOwnerOrAnAlreadyDisabledFlowSendsNothing(): void {
		$ownerless = self::liveSchedule();
		$ownerless->setOwner(null);
		$disabled = self::liveSchedule();
		$disabled->setEnabled(false);

		foreach ([$ownerless, $disabled] as $flow) {
			$this->recorder(mapper: $this->mapperFinding($flow), manager: $this->recordingManager())
				->record(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));
			$this->assertFalse((bool) $flow->getEnabled());
		}

		$this->assertSame([], $this->sent);
	}//end testNoOwnerOrAnAlreadyDisabledFlowSendsNothing()

	/**
	 * A notice that cannot be sent is logged; the switch-off stands.
	 *
	 * @return void
	 */
	public function testAFailedNoticeIsLoggedAndTheSwitchOffStands(): void {
		$flow   = self::liveSchedule();
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('Could not tell the flow owner its schedule was switched off'));

		$this->recorder(mapper: $this->mapperFinding($flow), manager: null, logger: $logger)
			->record(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));

		$this->assertFalse((bool) $flow->getEnabled());
	}//end testAFailedNoticeIsLoggedAndTheSwitchOffStands()

	/**
	 * A flow that cannot be read is logged, never thrown: the refusal is the caller's to throw.
	 *
	 * @return void
	 */
	public function testAnUnreadableFlowIsLoggedNotThrown(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willThrowException(new \RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('Could not record the unattributed refusal on the flow: gone'));

		$this->recorder(mapper: $mapper, manager: null, logger: $logger)
			->record(refusal: new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule'));
	}//end testAnUnreadableFlowIsLoggedNotThrown()

	/**
	 * The subject the service announces is the one the renderer knows.
	 *
	 * @return void
	 */
	public function testTheSubjectMatchesTheServiceAndTheRenderer(): void {
		$this->assertSame(FlowUnattributedRecorder::SUBJECT_SCHEDULE_DISABLED, FlowRunService::SUBJECT_SCHEDULE_DISABLED);
		$this->assertSame(FlowUnattributedRecorder::SUBJECT_SCHEDULE_DISABLED, FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED);
	}//end testTheSubjectMatchesTheServiceAndTheRenderer()
}//end class
