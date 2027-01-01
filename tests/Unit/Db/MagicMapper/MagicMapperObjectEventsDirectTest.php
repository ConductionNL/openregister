<?php

/**
 * Which lifecycle event a MagicMapper write announces, and when it is handed to a background job.
 *
 * A create may defer its created-event to a job (opt-in, `defer_object_events`), but never
 * when the caller asks to wait, never without a uuid to re-read, and never at the cost of
 * losing the event: when the job list cannot be reached or refuses the job, the event is
 * dispatched inline. An update that was written announces itself inline unless a system
 * operation withholds lifecycle events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\DraftCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Service\Object\FacetCacheVersionInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeferredChangeEvents::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ObjectEventDeferral::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeferredChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MagicMapperObjectEventsDirectTest extends TestCase {

	/**
	 * The events dispatched through the mapper's dispatcher.
	 *
	 * @var array<int, object>
	 */
	private array $dispatched = [];

	/**
	 * The jobs added to the job list: [class, argument].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $queued = [];

	/**
	 * Warnings logged, by message.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * The facet freshness bumps: [register, schema].
	 *
	 * @var array<int, array{0: string|null, 1: string|null}>
	 */
	private array $facetBumps = [];

	/**
	 * Per dispatched event, whether a quiet write frame was active when it went out.
	 *
	 * @var array<int, bool>
	 */
	private array $quietAtDispatch = [];

	/**
	 * Clear the after-commit queue around each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		(new AfterCommitQueue())->reset();
	}//end setUp()

	/**
	 * Clear the after-commit queue around each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new AfterCommitQueue())->reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A mapper whose collaborators are doubles.
	 *
	 * @param bool $defers Whether `defer_object_events` is on.
	 * @param IJobList|\Throwable $jobList The job list the container gives, or what it throws.
	 * @param string $effects The caller's X-OpenRegister-Effects header.
	 * @param array<int, string> $methods Mapper methods to double.
	 *
	 * @return MagicMapper&MockObject The mapper.
	 */
	private function mapper(bool $defers = true, IJobList|\Throwable|null $jobList = null, string $effects = '', array $methods = []): MagicMapper&MockObject {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($app === 'openregister' && $key === ObjectEventDeferral::SETTING && $defers === true) ? '1' : $default
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === ObjectEventDeferral::HEADER) ? $effects : ''
		);

		if ($jobList === null) {
			$jobList = $this->jobList();
		}

		$facetVersions = $this->createMock(FacetCacheVersionInterface::class);
		$facetVersions->method('bump')->willReturnCallback(
			function (?string $register, ?string $schema): void {
				$this->facetBumps[] = [$register, $schema];
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($request, $jobList, $facetVersions): mixed {
				if ($id === IRequest::class) {
					return $request;
				}

				if ($id === FacetCacheVersionInterface::class) {
					return $facetVersions;
				}

				if ($jobList instanceof \Throwable) {
					throw $jobList;
				}

				return $jobList;
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->dispatched[]      = $event;
				$this->quietAtDispatch[] = (new QuietWrites())->active();
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$values = [
			'appConfig' => $appConfig,
			'container' => $container,
			'userSession' => $session,
			'eventDispatcher' => $events,
			'logger' => $logger,
			'db' => $db,
		];
		foreach ($values as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * A job list that records what it is given, or refuses.
	 *
	 * @param \Throwable|null $refusal What add() throws, if anything.
	 *
	 * @return IJobList The job list.
	 */
	private function jobList(?\Throwable $refusal = null): IJobList {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $job, mixed $argument = null) use ($refusal): void {
				if ($refusal !== null) {
					throw $refusal;
				}

				$this->queued[] = [$job, $argument];
			}
		);

		return $jobList;
	}//end jobList()

	/**
	 * Register 3 / schema 8.
	 *
	 * @return RegisterSchema The pair.
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(8);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * An object with the given uuid and status.
	 *
	 * @param string $uuid The uuid.
	 * @param string|null $status The status.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid = 'u-1', ?string $status = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		if ($status !== null) {
			$object->setStatus($status);
		}

		return $object;
	}//end object()

	/**
	 * Call a private mapper method.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string $method The method.
	 * @param mixed ...$args Its arguments, by name.
	 *
	 * @return mixed What it returns.
	 */
	private function call(MagicMapper $mapper, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(MagicMapper::class, $method))->invoke($mapper, ...$args);
	}//end call()

	/**
	 * The classes of the dispatched events.
	 *
	 * @return array<int, string> Class names.
	 */
	private function dispatchedClasses(): array {
		return array_map(static fn (object $event): string => $event::class, $this->dispatched);
	}//end dispatchedClasses()

	// --------------------------------------------------- deferred created event

	/**
	 * With the setting off nothing is deferred and the job list is not asked.
	 *
	 * @return void
	 */
	public function testNoDeferralWhenTheSettingIsOff(): void {
		$mapper = $this->mapper(defers: false, jobList: new RuntimeException('must not be asked'));

		$this->assertFalse($this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(), table: $this->table()));
		$this->assertSame([], $this->queued);
		$this->assertSame([], $this->warnings);
	}//end testNoDeferralWhenTheSettingIsOff()

	/**
	 * A caller that asks to wait for the effects is never deferred.
	 *
	 * @return void
	 */
	public function testNoDeferralWhenTheCallerWaits(): void {
		$mapper = $this->mapper(effects: ' SYNC ');

		$this->assertFalse($this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(), table: $this->table()));
		$this->assertSame([], $this->queued);
	}//end testNoDeferralWhenTheCallerWaits()

	/**
	 * Without a uuid the job could not re-read the object, so it is dispatched inline.
	 *
	 * @return void
	 */
	public function testNoDeferralWithoutAUuid(): void {
		$mapper = $this->mapper();

		$this->assertFalse($this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(uuid: ''), table: $this->table()));
		$this->assertSame([], $this->queued);
	}//end testNoDeferralWithoutAUuid()

	/**
	 * An unreachable job list is logged and the event falls back to inline.
	 *
	 * @return void
	 */
	public function testAnUnreachableJobListFallsBackToInline(): void {
		$mapper = $this->mapper(jobList: new RuntimeException('no job list'));

		$this->assertFalse($this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(), table: $this->table()));
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('dispatching inline instead: no job list', $this->warnings[0]);
	}//end testAnUnreachableJobListFallsBackToInline()

	/**
	 * A deferred create queues one job carrying the object, its place, the action and the acting user.
	 *
	 * @return void
	 */
	public function testADeferredCreateQueuesTheJobWithTheActingUser(): void {
		$mapper = $this->mapper();

		$this->assertTrue($this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(), table: $this->table()));
		$this->assertSame(
			[[JobHandles::DEFERRED_OBJECT_EVENT, ['uuid' => 'u-1', 'registerId' => 3, 'schemaId' => 8, 'action' => 'created', 'user' => 'anja']]],
			$this->queued
		);
		$this->assertSame([], $this->dispatched);
	}//end testADeferredCreateQueuesTheJobWithTheActingUser()

	/**
	 * Inside a transaction the job is queued only on commit, and not at all on a roll back.
	 *
	 * @return void
	 */
	public function testTheJobWaitsForTheCommit(): void {
		$mapper = $this->mapper();

		(new AfterCommitQueue())->open();
		$this->assertTrue($this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(), table: $this->table()));
		$this->assertSame([], $this->queued);
		(new AfterCommitQueue())->rollBack();
		$this->assertSame([], $this->queued);

		(new AfterCommitQueue())->open();
		$this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(uuid: 'u-2'), table: $this->table());
		(new AfterCommitQueue())->commit();
		$this->assertCount(1, $this->queued);
		$this->assertSame('u-2', $this->queued[0][1]['uuid']);
	}//end testTheJobWaitsForTheCommit()

	/**
	 * A job list that refuses the job does not lose the event: it is logged and dispatched inline.
	 *
	 * @return void
	 */
	public function testARefusedJobIsDispatchedInline(): void {
		$mapper = $this->mapper(jobList: $this->jobList(refusal: new RuntimeException('queue full')));
		$object = $this->object();

		$this->assertTrue($this->call($mapper, 'dispatchCreatedDeferred', entity: $object, table: $this->table()));
		$this->assertSame([ObjectCreatedEvent::class], $this->dispatchedClasses());
		$this->assertSame($object, $this->dispatched[0]->getObject());
		$this->assertStringContainsString('queue full', $this->warnings[0]);
	}//end testARefusedJobIsDispatchedInline()

	/**
	 * A refused job of a quiet write is dispatched inline inside a quiet frame, even when the
	 * commit runs after the write's own quiet frame has ended; a write that was not quiet is not.
	 *
	 * @return void
	 */
	public function testARefusedJobKeepsTheQuietnessOfItsWrite(): void {
		$mapper = $this->mapper(jobList: $this->jobList(refusal: new RuntimeException('queue full')));

		(new AfterCommitQueue())->open();
		(new QuietWrites())->during(
			operation: function () use ($mapper): void {
				$this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(), table: $this->table());
			}
		);
		$this->call($mapper, 'dispatchCreatedDeferred', entity: $this->object(uuid: 'u-2'), table: $this->table());
		$this->assertSame([], $this->dispatched);
		(new AfterCommitQueue())->commit();

		$this->assertSame([ObjectCreatedEvent::class, ObjectCreatedEvent::class], $this->dispatchedClasses());
		$this->assertSame([true, false], $this->quietAtDispatch);
	}//end testARefusedJobKeepsTheQuietnessOfItsWrite()

	// ------------------------------------------------------- insert announcement

	/**
	 * A create that is deferred dispatches nothing inline.
	 *
	 * @return void
	 */
	public function testAnnounceInsertDefersAPublishedCreate(): void {
		$mapper = $this->mapper();

		$this->call($mapper, 'announceInsert', inserted: $this->object(), target: $this->table());

		$this->assertSame([], $this->dispatched);
		$this->assertCount(1, $this->queued);
	}//end testAnnounceInsertDefersAPublishedCreate()

	/**
	 * A deferred create moves the facet counter in this request, once the write commits,
	 * so a filter offers the value just written before cron runs the job.
	 *
	 * @return void
	 */
	public function testADeferredCreateMovesTheFacetCounterAfterTheCommit(): void {
		$mapper = $this->mapper();
		$object = $this->object();
		$object->setRegister('3');
		$object->setSchema('8');

		(new AfterCommitQueue())->open();
		$this->call($mapper, 'announceInsert', inserted: $object, target: $this->table());
		$this->assertSame([], $this->facetBumps);
		(new AfterCommitQueue())->commit();

		$this->assertSame([['3', '8']], $this->facetBumps);
		$this->assertSame([], $this->dispatched);
		$this->assertCount(1, $this->queued);
	}//end testADeferredCreateMovesTheFacetCounterAfterTheCommit()

	/**
	 * A rolled-back deferred create moves no facet counter.
	 *
	 * @return void
	 */
	public function testARolledBackDeferredCreateMovesNoFacetCounter(): void {
		$mapper = $this->mapper();

		(new AfterCommitQueue())->open();
		$this->call($mapper, 'announceInsert', inserted: $this->object(), target: $this->table());
		(new AfterCommitQueue())->rollBack();

		$this->assertSame([], $this->facetBumps);
	}//end testARolledBackDeferredCreateMovesNoFacetCounter()

	/**
	 * An inline create leaves the facet counter to FacetCacheInvalidationListener.
	 *
	 * @return void
	 */
	public function testAnInlineCreateLeavesTheFacetCounterToTheListener(): void {
		$mapper = $this->mapper(defers: false);

		$this->call($mapper, 'announceInsert', inserted: $this->object(), target: $this->table());

		$this->assertSame([], $this->facetBumps);
		$this->assertSame([ObjectCreatedEvent::class], $this->dispatchedClasses());
	}//end testAnInlineCreateLeavesTheFacetCounterToTheListener()

	/**
	 * A draft is announced inline as a draft and never queued.
	 *
	 * @return void
	 */
	public function testAnnounceInsertDispatchesADraftInline(): void {
		$mapper = $this->mapper();

		$this->call($mapper, 'announceInsert', inserted: $this->object(status: ObjectEntity::STATUS_DRAFT), target: $this->table());

		$this->assertSame([DraftCreatedEvent::class], $this->dispatchedClasses());
		$this->assertSame([], $this->queued);
	}//end testAnnounceInsertDispatchesADraftInline()

	/**
	 * Without deferral a create is announced inline as created.
	 *
	 * @return void
	 */
	public function testAnnounceInsertWithoutDeferralIsInline(): void {
		$mapper = $this->mapper(defers: false);

		$this->call($mapper, 'announceInsert', inserted: $this->object(), target: $this->table());

		$this->assertSame([ObjectCreatedEvent::class], $this->dispatchedClasses());
	}//end testAnnounceInsertWithoutDeferralIsInline()

	/**
	 * A create that replaced a stored row is announced as an update of that row, once.
	 *
	 * @return void
	 */
	public function testAnnounceInsertOfAReplacedRowIsAnUpdate(): void {
		$mapper = $this->mapper();
		$old = $this->object();
		$new = $this->object();
		(new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'replacedByLastInsert'))->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), $old);

		$this->call($mapper, 'announceInsert', inserted: $new, target: $this->table());

		$this->assertSame([ObjectUpdatedEvent::class], $this->dispatchedClasses());
		$this->assertSame($new, $this->dispatched[0]->getNewObject());
		$this->assertSame($old, $this->dispatched[0]->getOldObject());
		$this->assertNull((new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'replacedByLastInsert'))->getValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper)));
		$this->assertSame([], $this->queued);
	}//end testAnnounceInsertOfAReplacedRowIsAnUpdate()

	/**
	 * A system operation withholds the announcement and still forgets the replaced row.
	 *
	 * @return void
	 */
	public function testAnnounceInsertIsWithheldDuringASystemOperation(): void {
		$mapper = $this->mapper();
		(new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'replacedByLastInsert'))->setValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper), $this->object());

		(new SystemOperationContext())->run(fn () => $this->call($mapper, 'announceInsert', inserted: $this->object(), target: $this->table()));

		$this->assertSame([], $this->dispatched);
		$this->assertSame([], $this->queued);
		$this->assertNull((new ReflectionProperty(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class, 'replacedByLastInsert'))->getValue((new \ReflectionMethod(MagicMapper::class, 'writeState'))->invoke($mapper)));
	}//end testAnnounceInsertIsWithheldDuringASystemOperation()

	/**
	 * A create inside a system operation still moves the facet counter once it commits.
	 *
	 * No event reaches FacetCacheInvalidationListener, so without this a seeded
	 * object stays out of the facet buckets until the cached response expires.
	 *
	 * @return void
	 */
	public function testACreateDuringASystemOperationMovesTheFacetCounterAfterTheCommit(): void {
		$mapper = $this->mapper();
		$object = $this->object();
		$object->setRegister('3');
		$object->setSchema('8');

		(new AfterCommitQueue())->open();
		(new SystemOperationContext())->run(fn () => $this->call($mapper, 'announceInsert', inserted: $object, target: $this->table()));
		$this->assertSame([], $this->facetBumps);
		(new AfterCommitQueue())->commit();

		$this->assertSame([['3', '8']], $this->facetBumps);
		$this->assertSame([], $this->dispatched);
	}//end testACreateDuringASystemOperationMovesTheFacetCounterAfterTheCommit()

	/**
	 * A rolled-back create inside a system operation moves no facet counter.
	 *
	 * @return void
	 */
	public function testARolledBackCreateDuringASystemOperationMovesNoFacetCounter(): void {
		$mapper = $this->mapper();

		(new AfterCommitQueue())->open();
		(new SystemOperationContext())->run(fn () => $this->call($mapper, 'announceInsert', inserted: $this->object(), target: $this->table()));
		(new AfterCommitQueue())->rollBack();

		$this->assertSame([], $this->facetBumps);
	}//end testARolledBackCreateDuringASystemOperationMovesNoFacetCounter()

	// ----------------------------------------------------------------- update

	/**
	 * A written update with its old object and place is announced inline with both objects.
	 *
	 * @return void
	 */
	public function testAWrittenUpdateIsAnnouncedInline(): void {
		$mapper = $this->mapper(defers: false, methods: ['updateObjectEntity']);
		$table = $this->table();
		$entity = $this->object();
		$old = $this->object();
		$written = $this->object();
		$mapper->expects($this->once())->method('updateObjectEntity')
			->with($entity, $table->register, $table->schema, $old)
			->willReturn($written);

		$result = $mapper->updateChange(new MagicObjectChange(entity: $entity, oldEntity: $old), $table);

		$this->assertSame($written, $result);
		$this->assertSame([ObjectUpdatedEvent::class], $this->dispatchedClasses());
		$this->assertSame($written, $this->dispatched[0]->getNewObject());
		$this->assertSame($old, $this->dispatched[0]->getOldObject());
	}//end testAWrittenUpdateIsAnnouncedInline()

	/**
	 * During a system operation the update is written but not announced.
	 *
	 * @return void
	 */
	public function testAnUpdateDuringASystemOperationIsNotAnnounced(): void {
		$mapper = $this->mapper(methods: ['updateObjectEntity']);
		$written = $this->object();
		$mapper->method('updateObjectEntity')->willReturn($written);

		$result = (new SystemOperationContext())->run(
			fn () => $mapper->updateChange(new MagicObjectChange(entity: $this->object(), oldEntity: $this->object()), $this->table())
		);

		$this->assertSame($written, $result);
		$this->assertSame([], $this->dispatched);
		$this->assertSame([], $this->queued);
	}//end testAnUpdateDuringASystemOperationIsNotAnnounced()

	/**
	 * An update inside a system operation is not announced but still moves the facet counter.
	 *
	 * @return void
	 */
	public function testAnUpdateDuringASystemOperationMovesTheFacetCounter(): void {
		$mapper = $this->mapper(methods: ['updateObjectEntity']);
		$written = $this->object();
		$written->setRegister('4');
		$written->setSchema('9');
		$mapper->method('updateObjectEntity')->willReturn($written);

		(new SystemOperationContext())->run(
			fn () => $mapper->updateChange(new MagicObjectChange(entity: $this->object(), oldEntity: $this->object()), $this->table())
		);

		$this->assertSame([['4', '9']], $this->facetBumps);
		$this->assertSame([], $this->dispatched);
	}//end testAnUpdateDuringASystemOperationMovesTheFacetCounter()

	/**
	 * An inline update leaves the facet counter to FacetCacheInvalidationListener.
	 *
	 * @return void
	 */
	public function testAnInlineUpdateLeavesTheFacetCounterToTheListener(): void {
		$mapper = $this->mapper(defers: false, methods: ['updateObjectEntity']);
		$mapper->method('updateObjectEntity')->willReturn($this->object());

		$mapper->updateChange(new MagicObjectChange(entity: $this->object(), oldEntity: $this->object()), $this->table());

		$this->assertSame([], $this->facetBumps);
		$this->assertSame([ObjectUpdatedEvent::class], $this->dispatchedClasses());
	}//end testAnInlineUpdateLeavesTheFacetCounterToTheListener()

	// ------------------------------------------------------------ soft delete

	/**
	 * A soft delete inside a system operation is not announced but moves the facet counter per object.
	 *
	 * @return void
	 */
	public function testASoftDeleteDuringASystemOperationMovesTheFacetCounter(): void {
		$mapper = $this->mapper();
		$first = $this->object(uuid: 'u-1');
		$first->setRegister('3');
		$first->setSchema('8');
		$second = $this->object(uuid: 'u-2');
		$second->setRegister('3');
		$second->setSchema('9');
		$completed = [['entity' => $first, 'old' => $this->object()], ['entity' => $second, 'old' => $this->object()]];

		$result = (new SystemOperationContext())->run(fn () => $this->call($mapper, 'announceSoftDeleted', completed: $completed));

		$this->assertSame([$first, $second], $result);
		$this->assertSame([['3', '8'], ['3', '9']], $this->facetBumps);
		$this->assertSame([], $this->dispatched);
	}//end testASoftDeleteDuringASystemOperationMovesTheFacetCounter()

	/**
	 * An announced soft delete leaves the facet counter to FacetCacheInvalidationListener.
	 *
	 * @return void
	 */
	public function testAnAnnouncedSoftDeleteLeavesTheFacetCounterToTheListener(): void {
		$mapper = $this->mapper();

		$this->call($mapper, 'announceSoftDeleted', completed: [['entity' => $this->object(), 'old' => $this->object()]]);

		$this->assertSame([], $this->facetBumps);
		$this->assertSame([ObjectUpdatedEvent::class], $this->dispatchedClasses());
	}//end testAnAnnouncedSoftDeleteLeavesTheFacetCounterToTheListener()
}//end class
