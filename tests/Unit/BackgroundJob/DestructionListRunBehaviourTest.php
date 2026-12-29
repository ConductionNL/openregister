<?php

/**
 * DestructionListRun claims only an approved list, re-checks every entry and records the outcome.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Service\ExecutedDestruction;
use Exception;
use OCA\OpenRegister\BackgroundJob\DestructionListRun;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\RecordStateInterface;
use OCA\OpenRegister\Service\Deletion\ApprovedObjectDeleter;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\CopySealerInterface;
use OCA\OpenRegister\Kernel\Contracts\ExportKeySealersInterface;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\SaveObjectArgs;

/**
 * Behaviour of DestructionListRun::execute().
 */
class DestructionListRunBehaviourTest extends TestCase {

	/**
	 * Objects the mapper knows, by uuid.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $objects = [];

	/**
	 * Uuids whose find() throws.
	 *
	 * @var string[]
	 */
	private array $unreadable = [];

	/**
	 * Uuids under an active legal hold.
	 *
	 * @var string[]
	 */
	private array $held = [];

	/**
	 * Uuids deleted, in order.
	 *
	 * @var string[]
	 */
	private array $deleted = [];

	/** @var list<bool> Whether each delete asked to destroy the row. */
	private array $permanent = [];

	/**
	 * Uuids whose delete throws.
	 *
	 * @var string[]
	 */
	private array $undeletable = [];

	/**
	 * Audit entries written: [uuid, action, context, archiefstatus at write time].
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $audits = [];

	/**
	 * Snapshots of every object passed to update().
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $updates = [];

	/**
	 * Certificate saves: [register, schema, data].
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $certificateSaves = [];

	/**
	 * Warning messages logged.
	 *
	 * @var string[]
	 */
	private array $warnings = [];

	/**
	 * Info messages logged.
	 *
	 * @var string[]
	 */
	private array $infos = [];

	/**
	 * Notifications sent: [user, object type, object id, subject, params].
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $notified = [];

	/**
	 * Number of times the destruction frame was opened.
	 *
	 * @var integer
	 */
	private int $frames = 0;

	/**
	 * The export-key sealer the list's organisation has, or null for none.
	 *
	 * @var CopySealerInterface|null
	 */
	private ?CopySealerInterface $sealer = null;

	/**
	 * Organisations the sealers were asked about.
	 *
	 * @var string[]
	 */
	private array $sealersAsked = [];

	/**
	 * Build a list object with the given status and entries.
	 *
	 * @param string                     $status  List status.
	 * @param list<array<string, mixed>> $entries List entries.
	 * @param array<string, mixed>       $extra   Extra list fields.
	 *
	 * @return ObjectEntity
	 */
	private function listObject(string $status, array $entries, array $extra = []): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid('list-1');
		$list->setObject(array_merge(['status' => $status, 'objects' => $entries], $extra));
		$this->objects['list-1'] = $list;
		return $list;
	}

	/**
	 * Register a destroyable object.
	 *
	 * @param string $uuid Object uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema('8');
		$object->setRetention(['archiefnominatie' => 'vernietigen']);
		$this->objects[$uuid] = $object;
		return $object;
	}

	/**
	 * Build the run against scripted collaborators.
	 *
	 * @param array<string, mixed>     $settings  Archival settings.
	 * @param string[]|null|string     $archivist Members of the archivist group; null for no group, 'throw' to fail.
	 * @param bool                     $certFails Whether the certificate save throws.
	 *
	 * @return DestructionListRun
	 */
	private function makeRun(array $settings = [], array|string|null $archivist = [], bool $certFails = false): DestructionListRun {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);
		$logger->method('info')->willReturnCallback(
			function (string $message): void {
				$this->infos[] = $message;
			}
		);

		$mapper = $this->createMock(ObjectReaderInterface::class);
		$mapper->method('find')->willReturnCallback(
			function (string|int $id): ObjectEntity {
				if (in_array($id, $this->unreadable, true) === true) {
					throw new RuntimeException('not found '.$id);
				}

				return $this->objects[$id];
			}
		);
		$stored = $this->createMock(MagicObjectWriterInterface::class);
		$stored->method('update')->willReturnCallback(
			function (ObjectEntity $entity): ObjectEntity {
				$this->updates[] = $entity->getObject();
				return $entity;
			}
		);

		$retention = $this->createMock(RetentionServiceInterface::class);
		$retention->method('hasActiveLegalHold')->willReturnCallback(
			fn (ObjectEntity $object): bool => in_array($object->getUuid(), $this->held, true)
		);
		$retention->method('certify')->willReturnCallback(
			fn (ExecutedDestruction $execution): array => ['certificateFor' => $execution->destructionList['status'], 'count' => $execution->destroyedCount, 'at' => $execution->executedAt]
		);

		$settingsReader = $this->createMock(ArchivalSettingsInterface::class);
		$settingsReader->method('getArchivalSettingsOnly')->willReturn($settings);

		$audit = $this->createMock(ObjectAuditRecorderInterface::class);
		$audit->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $entry): void {
				$object         = $entry->object;
				$this->audits[] = [$object->getUuid(), $entry->action, $entry->context, ($object->getRetention()['archiefstatus'] ?? null)];
			}
		);

		$delete = $this->createMock(DeleteObject::class);
		$delete->method('deleteObject')->willReturnCallback(
			function (DeletionRequest $request, bool $rbac, bool $multitenancy): bool {
				[$register, $schema, $uuid, $original] = [$request->register, $request->schema, $request->uuid, $request->options->originalObjectId];
				if (in_array($uuid, $this->undeletable, true) === true) {
					throw new RuntimeException('locked '.$uuid);
				}

				$this->deleted[] = [$register, $schema, $uuid, $original, $rbac, $multitenancy];
				$this->permanent[] = $request->options->permanent;
				return true;
			}
		);

		$frame = $this->createMock(RetentionDestructionInterface::class);
		$frame->method('run')->willReturnCallback(
			function (callable $operation): mixed {
				$this->frames++;
				return $operation();
			}
		);

		$saver = $this->createMock(SaveObjectWriterInterface::class);
		$saver->method('saveObject')->willReturnCallback(
			SaveObjectArgs::callback(callback: function ($register, $schema, array $data) use ($certFails): ObjectEntity {
				if ($certFails === true) {
					throw new RuntimeException('cert store down');
				}

				$this->certificateSaves[] = [$register, $schema, $data];
				$saved = new ObjectEntity();
				$saved->setUuid('cert-uuid');
				return $saved;
			})
		);

		$notifications = $this->createMock(INotificationManager::class);
		$notifications->method('createNotification')->willReturnCallback(fn (): INotification => $this->notification());
		$notifications->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				$this->notified[] = $this->pending[spl_object_id($notification)];
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		if ($archivist === 'throw') {
			$groups->method('get')->willThrowException(new RuntimeException('groups down'));
		} else if ($archivist === null) {
			$groups->method('get')->with('archivaris')->willReturn(null);
		} else {
			$users = [];
			foreach ($archivist as $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$users[] = $user;
			}

			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn($users);
			$groups->method('get')->with('archivaris')->willReturn($group);
		}

		// The real Core facades over the mocked collaborators, so the run is
		// pinned down to the mapper, saver, deleter and frame calls it made before.
		$writer = new ObjectWrites(
mapper: $stored,
saver: $saver,
checks: new ObjectWriteChecks(validator: $this->createMock(ObjectValidatorInterface::class)),
runState: new ObjectWriteRunState(runLocks: $this->createMock(RunLockReleaseInterface::class), masters: $this->createMock(MasterRecomputeInterface::class))
);
		$destruction = new DestructionServices(
			scope: $this->createMock(DestructionScopeService::class),
			recorder: $this->createMock(DestructionRecorder::class),
			destroyRight: $this->createMock(DestroyRightService::class),
			clocks: $this->createMock(RetentionClockService::class),
			approvedDeleter: new ApprovedObjectDeleter(deleter: $delete, retentionDestruction: $frame)
		);

		$services = [
			RetentionServiceInterface::class    => $retention,
			ArchivalSettingsInterface::class    => $settingsReader,
			ObjectReaderInterface::class        => $mapper,
			ObjectWriterInterface::class        => $writer,
			ObjectAuditRecorderInterface::class => $audit,
			ObjectDestructionInterface::class   => $destruction,
			INotificationManager::class         => $notifications,
			IGroupManager::class                => $groups,
			ExportKeySealersInterface::class    => $this->sealers(),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => $services[$id]);

		return new DestructionListRun($container, $logger);
	}

	/**
	 * What each notification mock was given, by object id.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $pending = [];

	/**
	 * A notification mock that records what the run sets on it.
	 *
	 * @return INotification
	 */
	private function notification(): INotification {
		$mock = $this->createMock(INotification::class);
		$id   = spl_object_id($mock);
		$this->pending[$id] = [null, null, null, null, null, null];
		$mock->method('setApp')->willReturnCallback(
			function (string $app) use ($mock, $id): INotification {
				$this->pending[$id][5] = $app;
				return $mock;
			}
		);
		$mock->method('setUser')->willReturnCallback(
			function (string $user) use ($mock, $id): INotification {
				$this->pending[$id][0] = $user;
				return $mock;
			}
		);
		$mock->method('setDateTime')->willReturnSelf();
		$mock->method('setObject')->willReturnCallback(
			function (string $type, string $objectId) use ($mock, $id): INotification {
				$this->pending[$id][1] = $type;
				$this->pending[$id][2] = $objectId;
				return $mock;
			}
		);
		$mock->method('setSubject')->willReturnCallback(
			function (string $subject, array $params) use ($mock, $id): INotification {
				$this->pending[$id][3] = $subject;
				$this->pending[$id][4] = $params;
				return $mock;
			}
		);
		return $mock;
	}

	public function testListThatIsNotApprovedIsNeitherClaimedNorTouched(): void {
		$this->listObject('draft', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun()->execute('list-1');

		$this->assertSame([], $this->updates);
		$this->assertSame([], $this->deleted);
		$this->assertSame([], $this->audits);
		$this->assertSame(['[DestructionExecutionJob] List not approved: list-1'], $this->warnings);
	}

	public function testListWithoutStatusIsTreatedAsNotApproved(): void {
		$list = new ObjectEntity();
		$list->setUuid('list-1');
		$list->setObject(['objects' => [['uuid' => 'a']]]);
		$this->objects['list-1'] = $list;
		$this->object('a');

		$this->makeRun()->execute('list-1');

		$this->assertSame([], $this->updates);
		$this->assertSame([], $this->deleted);
	}

	public function testApprovedListIsClaimedAsExecutingBeforeAnyEntryIsDestroyed(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun()->execute('list-1');

		$this->assertCount(2, $this->updates);
		$this->assertSame('executing', $this->updates[0]['status']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $this->updates[0]['executingAt']);
		$this->assertArrayNotHasKey('executedAt', $this->updates[0]);
		$this->assertSame('executed', $this->updates[1]['status']);
	}

	public function testDestroyedObjectIsMarkedAuditedThenDeletedInsideTheDestructionFrame(): void {
		$this->listObject('approved', [['uuid' => 'a', 'classification' => '1.1']], ['approvals' => [['userId' => 'ann'], ['userId' => 'bob']]]);
		$this->object('a');

		$this->makeRun()->execute('list-1');

		$this->assertSame(
			[['a', 'archival.destroyed', ['destructionListUuid' => 'list-1', 'classification' => '1.1', 'approvedBy' => ['ann', 'bob']], RecordStateInterface::DESTROYED]],
			$this->audits
		);
		$this->assertSame(['archiefnominatie' => 'vernietigen', 'archiefstatus' => RecordStateInterface::DESTROYED], $this->objects['a']->getRetention());
		$this->assertSame([['7', '8', 'a', null, false, false]], $this->deleted);
		// Destroyed, not tombstoned: a soft delete keeps the row and its files until the purge date.
		$this->assertSame([true], $this->permanent);
		$this->assertSame(1, $this->frames);
		$this->assertSame(1, $this->updates[1]['destroyedCount']);
	}

	public function testAuditContextWithoutClassificationOrApprovalsCarriesNullAndEmpty(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun()->execute('list-1');

		$this->assertSame(['destructionListUuid' => 'list-1', 'classification' => null, 'approvedBy' => []], $this->audits[0][2]);
	}

	public function testObjectWithNullRetentionStillGetsTheDestroyedStatus(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$object = $this->object('a');
		$object->setRetention(null);

		$this->makeRun()->execute('list-1');

		$this->assertSame(['archiefstatus' => RecordStateInterface::DESTROYED], $object->getRetention());
	}

	public function testEntryWithoutUuidCountsAsErrorAndIsNotLookedUp(): void {
		$this->listObject('approved', [['classification' => 'A']]);

		$this->makeRun()->execute('list-1');

		$final = $this->updates[1];
		$this->assertSame(1, $final['skippedErrors']);
		$this->assertSame(0, $final['destroyedCount']);
		$this->assertSame([], $this->audits);
	}

	public function testRetainAndTransferDecisionsAreWithheldButDestroyIsCarriedOut(): void {
		$this->listObject(
			'approved',
			[
				['uuid' => 'keep', 'decision' => 'retain'],
				['uuid' => 'move', 'decision' => 'transfer'],
				['uuid' => 'go', 'decision' => 'destroy'],
			]
		);
		$this->object('keep');
		$this->object('move');
		$this->object('go');

		$this->makeRun()->execute('list-1');

		$this->assertSame(['go'], array_column($this->deleted, 2));
		$this->assertSame(['go'], array_column($this->audits, 0));
		$this->assertSame(2, $this->updates[1]['skippedDecisions']);
		$this->assertSame(1, $this->updates[1]['destroyedCount']);
		$this->assertContains('[DestructionExecutionJob] Refusing to destroy keep: review decision "retain"', $this->warnings);
		$this->assertContains('[DestructionExecutionJob] Refusing to destroy move: review decision "transfer"', $this->warnings);
		$this->assertArrayNotHasKey('archiefstatus', $this->objects['keep']->getRetention());
	}

	public function testAnAnonymiseAnswerOrNominationIsNeverDestroyedButADestroyAnswerIs(): void {
		$this->listObject(
			'approved',
			[
				['uuid' => 'answered', 'decision' => 'anonymise'],
				['uuid' => 'nominated', 'action' => 'anonymise'],
				['uuid' => 'overruled', 'action' => 'anonymise', 'decision' => 'destroy'],
				['uuid' => 'plain', 'action' => 'destroy'],
			]
		);
		foreach (['answered', 'nominated', 'overruled', 'plain'] as $uuid) {
			$this->object($uuid);
		}

		$this->makeRun()->execute('list-1');

		$this->assertSame(['overruled', 'plain'], array_column($this->deleted, 2));
		$this->assertSame(2, $this->updates[1]['skippedDecisions']);
		$this->assertContains('[DestructionExecutionJob] Refusing to destroy answered: review decision "anonymise"', $this->warnings);
		$this->assertContains('[DestructionExecutionJob] Refusing to destroy nominated: nominated for anonymising', $this->warnings);
		$this->assertArrayNotHasKey('archiefstatus', $this->objects['nominated']->getRetention());
	}

	/**
	 * An object on an approved list that is held at execution time is skipped, re-checked by the run itself.
	 *
	 * @spec openspec/specs/orphan-auth-remediation/spec.md#scenario-legal-hold-destruction-guard-survives-removal-of-the-pre-flight-duplicate
	 */
	public function testHeldObjectIsNeitherAuditedNorDeletedAndArchivistsAreNotified(): void {
		$this->listObject('approved', [['uuid' => 'held'], ['uuid' => 'free']]);
		$this->object('held');
		$this->object('free');
		$this->held = ['held'];

		$this->makeRun([], ['ann', 'bob'])->execute('list-1');

		$this->assertSame(['free'], array_column($this->deleted, 2));
		$this->assertSame(['free'], array_column($this->audits, 0));
		$this->assertArrayNotHasKey('archiefstatus', $this->objects['held']->getRetention());
		$this->assertSame(1, $this->updates[1]['skippedHolds']);
		$params = ['listUuid' => 'list-1', 'skippedCount' => 1];
		$this->assertSame(
			[
				['ann', 'destruction_list', 'list-1', 'destruction_holds_skipped', $params, 'openregister'],
				['bob', 'destruction_list', 'list-1', 'destruction_holds_skipped', $params, 'openregister'],
			],
			$this->notified
		);
	}

	public function testNoHoldsMeansNoNotification(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun([], ['ann'])->execute('list-1');

		$this->assertSame([], $this->notified);
	}

	public function testMissingArchivistGroupSendsNothing(): void {
		$this->listObject('approved', [['uuid' => 'held']]);
		$this->object('held');
		$this->held = ['held'];

		$this->makeRun([], null)->execute('list-1');

		$this->assertSame([], $this->notified);
		$this->assertSame('executed', $this->updates[1]['status']);
	}

	public function testNotificationFailureIsLoggedAndTheListStillEndsExecuted(): void {
		$this->listObject('approved', [['uuid' => 'held']]);
		$this->object('held');
		$this->held = ['held'];

		$this->makeRun([], 'throw')->execute('list-1');

		$this->assertContains('[DestructionExecutionJob] Hold notify error: groups down', $this->warnings);
		$this->assertSame('executed', $this->updates[1]['status']);
	}

	public function testUnreadableAndUndeletableObjectsAreCountedAsErrorsAndTheRestContinues(): void {
		$this->listObject('approved', [['uuid' => 'gone'], ['uuid' => 'locked'], ['uuid' => 'ok']]);
		$this->object('locked');
		$this->object('ok');
		$this->unreadable = ['gone'];
		$this->undeletable = ['locked'];

		$this->makeRun()->execute('list-1');

		$this->assertSame(['ok'], array_column($this->deleted, 2));
		$this->assertSame(2, $this->updates[1]['skippedErrors']);
		$this->assertSame(1, $this->updates[1]['destroyedCount']);
		$this->assertContains('[DestructionExecutionJob] Failed: gone: not found gone', $this->warnings);
		$this->assertContains('[DestructionExecutionJob] Failed: locked: locked locked', $this->warnings);
	}

	/**
	 * With a copy location configured, each object's restorable copy is
	 * written before it is destroyed, and the audited destruction names it
	 * (REQ-IPC-004).
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#requirement-a-destruction-writes-a-restorable-copy-first-req-ipc-004
	 */
	public function testTheCopyIsWrittenFirstAndTheDestructionNamesIt(): void {
		$location = sys_get_temp_dir() . '/or-destruction-copy-' . bin2hex(random_bytes(4));
		mkdir($location);
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		try {
			$this->makeRun(settings: ['destructionCopyLocation' => $location])->execute('list-1');

			$copy = $location . '/list-1/a.json';
			$this->assertFileExists($copy);
			$this->assertSame('a', json_decode((string) file_get_contents($copy), true)['uuid']);
			$this->assertSame($copy, $this->audits[0][2]['copy']);
			$this->assertSame([['7', '8', 'a', null, false, false]], $this->deleted);
		} finally {
			@unlink($location . '/list-1/a.json');
			@rmdir($location . '/list-1');
			@rmdir($location);
		}
	}

	/**
	 * The sealers the run resolves for an encrypted copy, answering {@see $sealer}.
	 *
	 * @return ExportKeySealersInterface
	 */
	private function sealers(): ExportKeySealersInterface {
		$sealers = $this->createMock(ExportKeySealersInterface::class);
		$sealers->method('sealerFor')->willReturnCallback(
			function (string $organisation): ?CopySealerInterface {
				$this->sealersAsked[] = $organisation;
				return $this->sealer;
			}
		);

		return $sealers;
	}

	/**
	 * A sealer that marks what it sealed, under a fixed fingerprint.
	 *
	 * @return CopySealerInterface
	 */
	private static function markingSealer(): CopySealerInterface {
		return new class implements CopySealerInterface {
			public function fingerprint(): string {
				return '0123456789abcdef';
			}

			public function seal(string $plain): string {
				return 'SEALED:' . strlen($plain);
			}
		};
	}

	/**
	 * With `required` and no usable export key nothing is destroyed, and the
	 * list's report names the organisation whose key is missing (D-6).
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	public function testRequiredEncryptionWithoutAKeyDestroysNothingAndTheReportNamesTheKey(): void {
		$location = sys_get_temp_dir() . '/or-destruction-copy-' . bin2hex(random_bytes(4));
		mkdir($location);
		$this->listObject('approved', [['uuid' => 'a'], ['uuid' => 'b']])->setOrganisation('org-1');
		$a = $this->object('a');
		$this->object('b');

		try {
			$this->makeRun(settings: ['destructionCopyLocation' => $location, 'destructionCopyEncryption' => 'required'])->execute('list-1');

			$this->assertSame([], $this->deleted);
			$this->assertSame([], $this->audits);
			$this->assertSame(['archiefnominatie' => 'vernietigen'], $a->getRetention());
			$final = $this->updates[1];
			$this->assertSame([0, 2], [$final['destroyedCount'], $final['skippedErrors']]);
			$this->assertStringContainsString('"org-1" has no usable export key', $final['copyRefusal']);
			$this->assertSame(['org-1'], $this->sealersAsked);
			$this->assertSame([], (array) glob($location . '/list-1/*'));
		} finally {
			@rmdir($location . '/list-1');
			@rmdir($location);
		}
	}

	/**
	 * With a usable export key the copy is encrypted and the recorded
	 * destruction names the copy and the key's fingerprint (D-6).
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	public function testAnEncryptedCopyIsNamedWithItsKeyFingerprint(): void {
		$location = sys_get_temp_dir() . '/or-destruction-copy-' . bin2hex(random_bytes(4));
		mkdir($location);
		$this->listObject('approved', [['uuid' => 'a']])->setOrganisation('org-1');
		$this->object('a');
		$this->sealer = self::markingSealer();

		try {
			$this->makeRun(settings: ['destructionCopyLocation' => $location, 'destructionCopyEncryption' => 'when-key'])->execute('list-1');

			$copy = $location . '/list-1/a.json.orsetenc';
			$this->assertStringStartsWith('SEALED:', (string) file_get_contents($copy));
			$this->assertFileDoesNotExist($location . '/list-1/a.json');
			$this->assertSame($copy, $this->audits[0][2]['copy']);
			$this->assertSame('0123456789abcdef', $this->audits[0][2]['copyKeyFingerprint']);
			$this->assertSame([['7', '8', 'a', null, false, false]], $this->deleted);
			$this->assertArrayNotHasKey('copyRefusal', $this->updates[1]);
		} finally {
			@unlink($location . '/list-1/a.json.orsetenc');
			@rmdir($location . '/list-1');
			@rmdir($location);
		}
	}

	/**
	 * A copy that cannot be written stops that destruction: the object is
	 * not marked, audited or deleted, the entry counts as an error, and the
	 * warning names the location (REQ-IPC-004).
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#requirement-a-destruction-writes-a-restorable-copy-first-req-ipc-004
	 * @spec openspec/specs/data-import-export/spec.md#scenario-no-copy-no-destruction
	 */
	public function testNoCopyNoDestruction(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$object = $this->object('a');

		$this->makeRun(settings: ['destructionCopyLocation' => '/nonexistent/copies'])->execute('list-1');

		$this->assertSame([], $this->deleted);
		$this->assertSame([], $this->audits);
		$this->assertSame(['archiefnominatie' => 'vernietigen'], $object->getRetention());
		$this->assertSame(1, $this->updates[1]['skippedErrors']);
		$this->assertSame(0, $this->updates[1]['destroyedCount']);
		$this->assertStringContainsString('"/nonexistent/copies"', implode("\n", $this->warnings));
	}

	public function testFinalListCarriesEveryCounterAndTheDoneLine(): void {
		$this->listObject(
			'approved',
			[['uuid' => 'a'], ['uuid' => 'b'], ['uuid' => 'held'], ['uuid' => 'keep', 'decision' => 'retain'], ['nouuid' => true]]
		);
		$this->object('a');
		$this->object('b');
		$this->object('held');
		$this->object('keep');
		$this->held = ['held'];

		$this->makeRun([], null)->execute('list-1');

		$final = $this->updates[1];
		$this->assertSame('executed', $final['status']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $final['executedAt']);
		$this->assertSame([2, 1, 1, 1], [$final['destroyedCount'], $final['skippedHolds'], $final['skippedErrors'], $final['skippedDecisions']]);
		$this->assertSame('[DestructionExecutionJob] Done: 2 destroyed, 1 held, 1 withheld by decision, 1 errors', end($this->infos));
	}

	public function testEntriesAreProcessedInConfiguredBatches(): void {
		$entries = [];
		for ($i = 1; $i <= 5; $i++) {
			$entries[] = ['uuid' => 'o'.$i];
			$this->object('o'.$i);
		}

		$this->listObject('approved', $entries);

		$this->makeRun(['destructionBatchSize' => 2])->execute('list-1');

		$batches = array_values(array_filter($this->infos, fn (string $line): bool => str_contains($line, 'Batch')));
		$this->assertSame(
			['[DestructionExecutionJob] Batch 1/3', '[DestructionExecutionJob] Batch 2/3', '[DestructionExecutionJob] Batch 3/3'],
			$batches
		);
		$this->assertSame(['o1', 'o2', 'o3', 'o4', 'o5'], array_column($this->deleted, 2));
	}

	public function testDefaultBatchSizeIsFifty(): void {
		$entries = [];
		for ($i = 1; $i <= 51; $i++) {
			$entries[] = ['uuid' => 'o'.$i, 'decision' => 'retain'];
		}

		$this->listObject('approved', $entries);

		$this->makeRun()->execute('list-1');

		$batches = array_values(array_filter($this->infos, fn (string $line): bool => str_contains($line, 'Batch')));
		$this->assertSame(['[DestructionExecutionJob] Batch 1/2', '[DestructionExecutionJob] Batch 2/2'], $batches);
	}

	public function testListWithoutObjectsKeyEndsExecutedWithZeroCounts(): void {
		$list = new ObjectEntity();
		$list->setUuid('list-1');
		$list->setObject(['status' => 'approved']);
		$this->objects['list-1'] = $list;

		$this->makeRun()->execute('list-1');

		$final = $this->updates[1];
		$this->assertSame('executed', $final['status']);
		$this->assertSame(0, $final['destroyedCount']);
		$this->assertSame([], array_filter($this->infos, fn (string $line): bool => str_contains($line, 'Batch')));
	}

	public function testCertificateIsSavedInTheArchivalRegisterAndLinkedOnTheList(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun(['archivalRegister' => 5, 'destructionListSchema' => 6])->execute('list-1');

		$this->assertCount(1, $this->certificateSaves);
		[$register, $schema, $data] = $this->certificateSaves[0];
		$this->assertSame([5, 6], [$register, $schema]);
		$this->assertSame('executed', $data['certificateFor']);
		$this->assertSame(1, $data['count']);
		$this->assertSame($this->updates[1]['executedAt'], $data['at']);
		$this->assertSame('cert-uuid', $this->updates[1]['certificateUuid']);
	}

	public function testCertificateIsNotSavedWithoutRegister(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun(['destructionListSchema' => 6])->execute('list-1');

		$this->assertSame([], $this->certificateSaves);
		$this->assertArrayNotHasKey('certificateUuid', $this->updates[1]);
	}

	public function testCertificateIsNotSavedWithoutSchema(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun(['archivalRegister' => 5])->execute('list-1');

		$this->assertSame([], $this->certificateSaves);
		$this->assertArrayNotHasKey('certificateUuid', $this->updates[1]);
	}

	public function testCertificateSaveFailureIsLoggedAndTheListStillEndsExecuted(): void {
		$this->listObject('approved', [['uuid' => 'a']]);
		$this->object('a');

		$this->makeRun(['archivalRegister' => 5, 'destructionListSchema' => 6], [], true)->execute('list-1');

		$this->assertContains('[DestructionExecutionJob] Certificate save error: cert store down', $this->warnings);
		$this->assertSame('executed', $this->updates[1]['status']);
		$this->assertArrayNotHasKey('certificateUuid', $this->updates[1]);
	}
}
