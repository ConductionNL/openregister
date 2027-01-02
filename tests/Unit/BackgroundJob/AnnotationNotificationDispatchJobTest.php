<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\AnnotationNotificationDispatchJob;
use OCA\OpenRegister\BackgroundJob\Support\DeferredEntryObjects;
use OCA\OpenRegister\BackgroundJob\ForwardedJobRunner;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolver;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Deferred dispatch parity with the inline listener: same triggers, same
 * old/new context pairing, stale entries no-op.
 */
class AnnotationNotificationDispatchJobTest extends TestCase {
	private IUserManager&MockObject $userManager;
	private DeferredEntryObjectResolver&MockObject $resolver;
	private NotificationRulesInterface&MockObject $dispatcher;
	private AnnotationNotificationDispatchJob $job;

	/** @var array<int, array{0: string, 1: string, 2: array}> */
	private array $dispatched = [];

	/** @var array<int, array{0: string, 1: array}> The trigger and the dispatched object's data. */
	private array $dispatchedData = [];

	protected function setUp(): void {
		parent::setUp();
		$this->userManager = $this->createMock(IUserManager::class);
		$this->resolver = $this->createMock(DeferredEntryObjectResolver::class);
		$this->dispatcher = $this->createMock(NotificationRulesInterface::class);

		$this->dispatched     = [];
		$this->dispatchedData = [];
		$this->dispatcher->method('dispatch')->willReturnCallback(
			function (ObjectEntity $object, string $trigger, array $context = []): void {
				$this->dispatched[]     = [(string)$object->getUuid(), $trigger, $context];
				$this->dispatchedData[] = [$trigger, $object->getObject()];
			}
		);

		$this->job = new AnnotationNotificationDispatchJob(
			new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $this->createMock(ITimeFactory::class), logger: $this->createMock(LoggerInterface::class)),
			new \OCA\OpenRegister\BackgroundJob\Support\AnnotationDispatchWork(entries: new DeferredEntryObjects(
				forwarded: new ForwardedJobRunner(
					time: $this->createMock(ITimeFactory::class),
					actor: new ActorForwardingServices(
						users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $this->createMock(IUserSession::class), manager: $this->userManager),
						organisation: $this->createMock(OrganisationService::class),
						logger: $this->createMock(LoggerInterface::class),
					)
				),
				resolver: $this->resolver
			), dispatcher: $this->dispatcher)
		);
	}

	private function runJob(array $entries): void {
		$user = $this->createMock(IUser::class);
		$this->userManager->method('get')->willReturn($user);

		$argument = (new DeferredListenerContext(userId: 'alice', orgUuid: null, entries: $entries))
			->toJobArguments();

		$method = (new \ReflectionClass($this->job))->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($this->job, $argument);
	}

	private function liveObject(string $uuid, array $data = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return $object;
	}

	public function testCreatedEntryDispatchesCreatedTrigger(): void {
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1'));

		$this->runJob([['uuid' => 'u1', 'register' => 'r', 'schema' => 's', 'trigger' => 'created']]);

		$this->assertSame([['u1', 'created', []]], $this->dispatched);
	}

	public function testCreatedEntryDispatchesOnTheDataAsTheCreateLeftIt(): void {
		// The live row already carries a later update (assigned to bob).
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1', ['assignee' => 'bob']));

		$this->runJob([['uuid' => 'u1', 'register' => 'r', 'schema' => 's', 'trigger' => 'created', 'data' => ['assignee' => null]]]);

		$this->assertSame([['created', ['id' => 'u1', 'assignee' => null]]], $this->dispatchedData);
	}

	public function testCreatedEntryWithoutDataFallsBackToTheLiveRow(): void {
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1', ['assignee' => 'bob']));

		$this->runJob([['uuid' => 'u1', 'register' => 'r', 'schema' => 's', 'trigger' => 'created']]);

		$this->assertSame([['created', ['id' => 'u1', 'assignee' => 'bob']]], $this->dispatchedData);
	}

	public function testNoteAddedEntryForwardsTheNoteContext(): void {
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1'));

		$this->runJob([
			[
				'uuid' => 'u1',
				'register' => 'r',
				'schema' => 's',
				'trigger' => 'noteAdded',
				'noteId' => '42',
				'actorType' => 'users',
				'actorId' => 'bob',
				'visibility' => 'internal',
			],
		]);

		$this->assertSame(
			[['u1', 'noteAdded', ['noteId' => '42', 'actorType' => 'users', 'actorId' => 'bob', 'visibility' => 'internal']]],
			$this->dispatched
		);
	}

	public function testTransitionEntryForwardsTheEventContext(): void {
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1'));

		$this->runJob([
			[
				'uuid' => 'u1',
				'register' => 'r',
				'schema' => 's',
				'trigger' => 'transition',
				'action' => 'approve',
				'from' => 'draft',
				'to' => 'published',
			],
		]);

		$this->assertSame(
			[['u1', 'transition', ['action' => 'approve', 'from' => 'draft', 'to' => 'published']]],
			$this->dispatched
		);
	}

	public function testUpdatedEntryDispatchesUpdatedAndCalculatedChangeWithOldNewContext(): void {
		// The job re-fetches CURRENT data for _newData; _oldData comes from
		// the snapshot captured at dispatch time.
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1', ['title' => 'after']));

		$this->runJob([
			[
				'uuid' => 'u1',
				'register' => 'r',
				'schema' => 's',
				'trigger' => 'updated',
				'oldData' => ['title' => 'before'],
			],
		]);

		$expectedContext = [
			// ObjectEntity::getObject() prepends the uuid as `id`.
			'_newData' => ['id' => 'u1', 'title' => 'after'],
			'_oldData' => ['title' => 'before'],
		];
		$this->assertSame(
			[
				['u1', 'updated', $expectedContext],
				['u1', 'calculatedChange', $expectedContext],
			],
			$this->dispatched
		);
	}

	public function testUpdatedEntryWithChangesComparesTheDataThatUpdateLeft(): void {
		// A later update set paymentReminderAt before this job ran; this
		// entry's own update only changed the notes, so its context must not
		// show the reminder as changed.
		$this->resolver->method('resolve')->willReturn(
			$this->liveObject('u1', ['notes' => 'two', 'paymentReminderAt' => '2026-12-07'])
		);

		$this->runJob([
			[
				'uuid' => 'u1',
				'register' => 'r',
				'schema' => 's',
				'trigger' => 'updated',
				'oldData' => ['notes' => 'one'],
				'changes' => ['set' => ['notes' => 'two'], 'unset' => []],
			],
		]);

		$expectedContext = [
			'_newData' => ['notes' => 'two'],
			'_oldData' => ['notes' => 'one'],
		];
		$this->assertSame(
			[
				['u1', 'updated', $expectedContext],
				['u1', 'calculatedChange', $expectedContext],
			],
			$this->dispatched
		);
	}

	public function testUpdatedEntryDispatchesTheObjectAsThatUpdateLeftIt(): void {
		// Two reassignments queued before the job ran: the live row already
		// holds the second assignee. The first entry's recipients and subject
		// read the dispatched object's data, so it must carry the first.
		$live = $this->liveObject('u1', ['assignedTo' => 'bob']);
		$this->resolver->method('resolve')->willReturn($live);
		$this->runJob([
			[
				'uuid' => 'u1',
				'register' => 'r',
				'schema' => 's',
				'trigger' => 'updated',
				'oldData' => ['assignedTo' => null],
				'changes' => ['set' => ['assignedTo' => 'alice'], 'unset' => []],
			],
		]);

		$assignees = array_map(static fn (array $sent): array => [$sent[0], ($sent[1]['assignedTo'] ?? null)], $this->dispatchedData);
		$this->assertSame([['updated', 'alice'], ['calculatedChange', 'alice']], $assignees);
		$this->assertSame('bob', $live->getObject()['assignedTo'], 'the live row is not changed');
	}

	public function testUpdatedEntryWithoutSnapshotDispatchesPlainUpdatedOnly(): void {
		$this->resolver->method('resolve')->willReturn($this->liveObject('u1', ['title' => 'after']));

		$this->runJob([['uuid' => 'u1', 'register' => 'r', 'schema' => 's', 'trigger' => 'updated']]);

		$this->assertSame([['u1', 'updated', []]], $this->dispatched);
	}

	public function testStaleEntryDispatchesNothing(): void {
		$this->resolver->method('resolve')->willReturn(null);

		$this->runJob([['uuid' => 'gone', 'register' => 'r', 'schema' => 's', 'trigger' => 'created']]);

		$this->assertSame([], $this->dispatched);
	}

	/**
	 * A failing dispatch is logged with the entry it was for, and the next entry is still dispatched.
	 *
	 * @return void
	 */
	public function testAFailedDispatchIsLoggedAndTheChunkCarriesOn(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$warnings = [];
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);
		$dispatcher = $this->createMock(NotificationRulesInterface::class);
		$dispatched = [];
		$dispatcher->method('dispatch')->willReturnCallback(
			static function (ObjectEntity $object, string $trigger) use (&$dispatched): void {
				if ($object->getUuid() === 'u1') {
					throw new \RuntimeException('mail down');
				}

				$dispatched[] = [(string) $object->getUuid(), $trigger];
			}
		);
		$this->resolver->method('resolve')->willReturnCallback(
			fn (array $entry): ObjectEntity => $this->liveObject((string) $entry['uuid'])
		);
		$this->job = new AnnotationNotificationDispatchJob(
			new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $this->createMock(ITimeFactory::class), logger: $logger),
			new \OCA\OpenRegister\BackgroundJob\Support\AnnotationDispatchWork(entries: new DeferredEntryObjects(
				forwarded: new ForwardedJobRunner(
					time: $this->createMock(ITimeFactory::class),
					actor: new ActorForwardingServices(
						users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $this->createMock(IUserSession::class), manager: $this->userManager),
						organisation: $this->createMock(OrganisationService::class),
						logger: $logger,
					)
				),
				resolver: $this->resolver
			), dispatcher: $dispatcher)
		);

		$this->runJob([
			['uuid' => 'u1', 'register' => 'r', 'schema' => 's', 'trigger' => 'created'],
			['uuid' => 'u2', 'register' => 'r', 'schema' => 's', 'trigger' => 'created'],
		]);

		$this->assertSame([['u2', 'created']], $dispatched);
		$failures = array_values(array_filter(
			$warnings,
			static fn (array $w): bool => $w[0] === '[AnnotationNotificationDispatchJob] Dispatch failed for entry'
		));
		$this->assertCount(1, $failures);
		$this->assertSame('u1', $failures[0][1]['uuid']);
		$this->assertSame('created', $failures[0][1]['trigger']);
		$this->assertSame('mail down', $failures[0][1]['error']);
	}
}
