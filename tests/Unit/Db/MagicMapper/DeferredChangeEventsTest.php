<?php

/**
 * An updated or deleted event goes to the job with its kept state, or falls back to inline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\MagicMapper\DeferredChangeEvents;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue;
use OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredChangeEvents::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredChange::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DeferredChangeEventsTest extends TestCase {

	/**
	 * What happened, in order.
	 *
	 * @var list<array>
	 */
	private array $trail = [];

	protected function tearDown(): void {
		(new AfterCommitQueue())->reset();
		parent::tearDown();
	}//end tearDown()

	private function events(
		string $setting = '1',
		string $header = '',
		bool $tableThere = true,
		bool $addFails = false,
		bool $keepFails = false,
		bool $withJobList = true
	): DeferredChangeEvents {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($setting): string {
				if ($key === ObjectEventDeferral::SETTING) {
					return $setting;
				}

				return $default;
			}
		);
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn($header);

		$snapshots = $this->createMock(DeferredEventSnapshots::class);
		$snapshots->method('available')->willReturn($tableThere);
		$snapshots->method('keep')->willReturnCallback(function (ObjectEntity $object) use ($keepFails): int {
			if ($keepFails === true) {
				throw new RuntimeException('insert refused');
			}

			$this->trail[] = ['keep', $object->getUuid()];
			return 12;
		});

		$jobs = $this->createMock(IJobList::class);
		$jobs->method('add')->willReturnCallback(function (string $job, array $argument) use ($addFails): void {
			if ($addFails === true) {
				throw new RuntimeException('queue down');
			}

			$this->trail[] = ['add', $job, $argument];
		});

		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($alice);

		return new DeferredChangeEvents(
			deferral: new ObjectEventDeferral(appConfig: $config, request: $request),
			snapshots: $snapshots,
			queue: new DeferredEventQueue(jobList: $withJobList === true ? $jobs : null, userSession: $session, logger: new NullLogger())
		);
	}//end events()

	private function object(string $uuid, ?string $status = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		if ($status !== null) {
			$object->setStatus($status);
		}

		return $object;
	}//end object()

	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(7);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	private function inline(): callable {
		return function (): void {
			$this->trail[] = ['inline'];
		};
	}//end inline()

	public function testAnUpdateKeepsTheOldStateAndQueuesTheJobAfterTheCommit(): void {
		(new AfterCommitQueue())->open();
		$handed = $this->events()->updated(
			new: $this->object('u-1'),
			old: $this->object('u-1-old'),
			table: $this->table(),
			inline: $this->inline()
		);

		self::assertTrue($handed);
		self::assertSame([['keep', 'u-1-old']], $this->trail, 'nothing is queued before the commit');

		(new AfterCommitQueue())->commit();
		self::assertSame(
			[
				['keep', 'u-1-old'],
				[
					'add',
					JobHandles::DEFERRED_OBJECT_EVENT,
					['uuid' => 'u-1', 'registerId' => 4, 'schemaId' => 7, 'action' => 'updated', 'snapshot' => 12, 'user' => 'alice'],
				],
			],
			$this->trail
		);
	}//end testAnUpdateKeepsTheOldStateAndQueuesTheJobAfterTheCommit()

	public function testARolledBackWriteQueuesNothing(): void {
		(new AfterCommitQueue())->open();
		$this->events()->deleted(object: $this->object('u-2'), table: $this->table(), inline: $this->inline());
		(new AfterCommitQueue())->rollBack();

		self::assertSame([['keep', 'u-2']], $this->trail);
	}//end testARolledBackWriteQueuesNothing()

	public function testADeleteKeepsTheDeletedObject(): void {
		self::assertTrue($this->events()->deleted(object: $this->object('u-2'), table: $this->table(), inline: $this->inline()));

		self::assertSame('deleted', $this->trail[1][2]['action']);
		self::assertSame(['keep', 'u-2'], $this->trail[0]);
	}//end testADeleteKeepsTheDeletedObject()

	public function testWithoutTheSettingOrWithTheSyncHeaderNothingIsDeferred(): void {
		$off = $this->events(setting: '');
		self::assertFalse($off->updated(new: $this->object('u-1'), old: $this->object('u-1'), table: $this->table(), inline: $this->inline()));
		self::assertFalse($this->events(header: 'Sync')->deleted(object: $this->object('u-1'), table: $this->table(), inline: $this->inline()));
		self::assertFalse($this->events(header: 'Sync')->updated(new: $this->object('u-1'), old: $this->object('u-1-old'), table: $this->table(), inline: $this->inline()), 'a caller that waits gets the update event inline');

		self::assertSame([], $this->trail);
	}//end testWithoutTheSettingOrWithTheSyncHeaderNothingIsDeferred()

	public function testDraftsStayInline(): void {
		$draft = $this->object('u-3', ObjectEntity::STATUS_DRAFT);

		self::assertFalse($this->events()->updated(new: $draft, old: $this->object('u-3'), table: $this->table(), inline: $this->inline()));
		self::assertFalse($this->events()->updated(new: $this->object('u-3'), old: $draft, table: $this->table(), inline: $this->inline()));
		self::assertFalse($this->events()->deleted(object: $draft, table: $this->table(), inline: $this->inline()));
		self::assertSame([], $this->trail);
	}//end testDraftsStayInline()

	public function testNoTableOrAFailedKeepFallsBackToInline(): void {
		self::assertFalse($this->events(tableThere: false)->deleted(object: $this->object('u-4'), table: $this->table(), inline: $this->inline()));
		self::assertFalse($this->events(keepFails: true)->deleted(object: $this->object('u-4'), table: $this->table(), inline: $this->inline()));

		self::assertSame([], $this->trail);
	}//end testNoTableOrAFailedKeepFallsBackToInline()

	public function testAQueueFailureAfterTheCommitDispatchesInline(): void {
		$failing = $this->events(addFails: true);
		self::assertTrue($failing->updated(new: $this->object('u-5'), old: $this->object('u-5'), table: $this->table(), inline: $this->inline()));

		self::assertSame([['keep', 'u-5'], ['inline']], $this->trail);
	}//end testAQueueFailureAfterTheCommitDispatchesInline()

	public function testWithoutAJobListNothingIsKeptAndTheEventStaysInline(): void {
		$events = $this->events(withJobList: false);
		self::assertFalse($events->updated(new: $this->object('u-6'), old: $this->object('u-6'), table: $this->table(), inline: $this->inline()));
		self::assertFalse($events->deleted(object: $this->object('u-6'), table: $this->table(), inline: $this->inline()));

		self::assertSame([], $this->trail);
	}//end testWithoutAJobListNothingIsKeptAndTheEventStaysInline()

	public function testAnObjectWithoutUuidStaysInline(): void {
		self::assertFalse($this->events()->deleted(object: new ObjectEntity(), table: $this->table(), inline: $this->inline()));

		self::assertSame([], $this->trail);
	}//end testAnObjectWithoutUuidStaysInline()

	public function testAQueueWithoutAJobListDispatchesInline(): void {
		$session = $this->createMock(IUserSession::class);
		$queue   = new DeferredEventQueue(jobList: null, userSession: $session, logger: new NullLogger());

		self::assertFalse($queue->available());
		$queue->afterCommit(argument: ['uuid' => 'u-7'], inline: $this->inline());

		self::assertSame([['inline']], $this->trail);
	}//end testAQueueWithoutAJobListDispatchesInline()
}//end class
