<?php

declare(strict_types=1);

/**
 * Destruction-list creation tests for DestructionCheckJob.
 *
 * Pins what the daily check does once objects are eligible: the destruction
 * list is saved as a register object into the configured register and schema,
 * with RBAC and multitenancy off, persisted and silent, and the archivist group
 * is told about the saved list. The saver is resolved from the container; the
 * container answers the concrete save handler and its writer contract with the
 * same instance, exactly as the app container's alias does.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\DestructionCheckJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\SaveObjectArgs;

/**
 * Tests that an eligible set becomes one saved destruction list and one review notice.
 */
class DestructionCheckJobListCreationTest extends TestCase {

	/**
	 * The arguments every saveObject() call received.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $saves = [];

	/**
	 * The subjects of the notifications sent.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $subjects = [];

	/**
	 * The messages logged at error level.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * The object sets the retention service was asked to build a list over.
	 *
	 * @var array<int, array<int, ObjectEntity>>
	 */
	private array $listedSets = [];

	/**
	 * An eligible set is saved as one destruction list and announced to the archivists.
	 *
	 * @return void
	 */
	public function testAnEligibleSetIsSavedAsOneListAndAnnounced(): void {
		$listData = ['title' => 'Destruction list', 'objects' => ['uuid-1', 'uuid-2']];

		$this->runJob(eligible: [new ObjectEntity(), new ObjectEntity()], listData: $listData);

		$this->assertSame([], $this->errors);
		$this->assertSame(
			[['reg-7', 'schema-9', $listData, null, false, false, true, true]],
			$this->saves
		);
		$this->assertSame(
			[['destruction_list_review', ['listUuid' => 'list-uuid-1', 'objectCount' => 2]]],
			$this->subjects
		);
	}//end testAnEligibleSetIsSavedAsOneListAndAnnounced()

	/**
	 * Records due for anonymising join the same list, after the ones to destroy.
	 *
	 * @return void
	 */
	public function testRecordsDueForAnonymisingJoinTheSameList(): void {
		$destroy   = new ObjectEntity();
		$anonymise = new ObjectEntity();
		$listData  = ['title' => 'Destruction list', 'objects' => ['uuid-1', 'uuid-2']];

		$this->runJob(eligible: [$destroy], listData: $listData, anonymisable: [$anonymise]);

		$this->assertSame([[$destroy, $anonymise]], $this->listedSets, 'one list, built over both sets');
		$this->assertSame(
			[['destruction_list_review', ['listUuid' => 'list-uuid-1', 'objectCount' => 2]]],
			$this->subjects
		);
	}//end testRecordsDueForAnonymisingJoinTheSameList()

	/**
	 * Nothing eligible saves nothing and announces nothing.
	 *
	 * @return void
	 */
	public function testNothingEligibleSavesNothing(): void {
		$this->runJob(eligible: [], listData: ['title' => 'unused']);

		$this->assertSame([], $this->errors);
		$this->assertSame([], $this->saves);
		$this->assertSame([], $this->subjects);
	}//end testNothingEligibleSavesNothing()

	/**
	 * A list the retention service could not build saves nothing.
	 *
	 * @return void
	 */
	public function testAListThatCouldNotBeBuiltSavesNothing(): void {
		$this->runJob(eligible: [new ObjectEntity()], listData: null);

		$this->assertSame([], $this->saves);
		$this->assertSame([], $this->subjects);
	}//end testAListThatCouldNotBeBuiltSavesNothing()

	/**
	 * Run the job's run() over a stubbed container.
	 *
	 * @param array<int, ObjectEntity> $eligible The objects the retention service finds eligible.
	 * @param array|null               $listData     The list the retention service builds.
	 * @param array<int, ObjectEntity> $anonymisable The objects it finds due for anonymising.
	 *
	 * @return void
	 */
	private function runJob(array $eligible, ?array $listData, array $anonymisable = []): void {
		$this->listedSets = [];
		$this->saves    = [];
		$this->subjects = [];
		$this->errors   = [];

		$container = $this->container(eligible: $eligible, listData: $listData, anonymisable: $anonymisable);
		$job       = new DestructionCheckJob($this->createMock(ITimeFactory::class), $container);

		$method = (new ReflectionClass(DestructionCheckJob::class))->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($job, null);
	}//end runJob()

	/**
	 * The stubbed app container.
	 *
	 * @param array<int, ObjectEntity> $eligible The objects the retention service finds eligible.
	 * @param array|null               $listData     The list the retention service builds.
	 * @param array<int, ObjectEntity> $anonymisable The objects it finds due for anonymising.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $eligible, ?array $listData, array $anonymisable = []): ContainerInterface {
		$retention = $this->createMock(RetentionServiceInterface::class);
		$retention->method('scanObjectsWithRetention')->willReturn(['objects' => [], 'scanned' => 0, 'truncated' => false]);
		$retention->method('getObjectsOnPendingDestructionLists')->willReturn([]);
		$retention->method('findEligibleForDestruction')->willReturn($eligible);
		$retention->method('findEligibleForAnonymisation')->willReturn($anonymisable);
		$retention->method('createDestructionList')->willReturnCallback(
			function (array $objects) use ($listData): ?array {
				$this->listedSets[] = $objects;
				return $listData;
			}
		);

		$settings = $this->createMock(ArchivalSettingsInterface::class);
		$settings->method('getArchivalSettingsOnly')->willReturn(
			['destructionListRegister' => 'reg-7', 'destructionListSchema' => 'schema-9', 'notificationLeadDays' => 30]
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('[]');

		$saved = new ObjectEntity();
		$saved->setUuid('list-uuid-1');
		$saver = $this->createMock(SaveObjectWriterInterface::class);
		$saver->method('saveObject')->willReturnCallback(
			SaveObjectArgs::callback(callback: function (mixed ...$args) use ($saved): ObjectEntity {
				// A mock fills in the defaulted trailing parameters; the job passes eight.
				$this->saves[] = array_slice($args, 0, 8);
				return $saved;
			})
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message): void {
				$this->errors[] = $message;
			}
		);

		$services = [
			LoggerInterface::class                 => $logger,
			RetentionServiceInterface::class       => $retention,
			ArchivalSettingsInterface::class => $settings,
			IAppConfig::class                      => $appConfig,
			SaveObject::class                      => $saver,
			ObjectWriterInterface::class           => new ObjectWrites(
mapper: $this->createMock(MagicObjectWriterInterface::class),
saver: $saver,
checks: new ObjectWriteChecks(validator: $this->createMock(ObjectValidatorInterface::class)),
runState: new ObjectWriteRunState(runLocks: $this->createMock(RunLockReleaseInterface::class), masters: $this->createMock(MasterRecomputeInterface::class))
),
			INotificationManager::class            => $this->notifications(),
			IGroupManager::class                   => $this->archivists(),
		];

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $services[$id]
		);
		return $container;
	}//end container()

	/**
	 * A notification manager that records each notification's subject.
	 *
	 * @return INotificationManager
	 */
	private function notifications(): INotificationManager {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function (): INotification {
				$notification = $this->createMock(INotification::class);
				foreach (['setApp', 'setUser', 'setDateTime', 'setObject'] as $setter) {
					$notification->method($setter)->willReturnSelf();
				}

				$notification->method('setSubject')->willReturnCallback(
					function (string $subject, array $parameters) use ($notification): INotification {
						$this->subjects[] = [$subject, $parameters];
						return $notification;
					}
				);
				return $notification;
			}
		);
		return $manager;
	}//end notifications()

	/**
	 * A group manager whose archivist group holds one user.
	 *
	 * @return IGroupManager
	 */
	private function archivists(): IGroupManager {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('archivist');

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$user]);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			static fn (string $gid): ?IGroup => $gid === 'archivaris' ? $group : null
		);
		return $groups;
	}//end archivists()
}//end class
