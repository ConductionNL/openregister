<?php

/**
 * Golden test for DeferredObjectEventJob::run().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\BackgroundJob
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\DeferredObjectEventJob;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\DraftCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Pins every call run() makes, whatever shape the job's constructor takes:
 * the job is built by reflection from a map of the collaborators below.
 *
 * @covers \OCA\OpenRegister\BackgroundJob\DeferredObjectEventJob
 * @uses \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor
 * @uses \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup
 * @uses \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Event\AbstractObjectEntityEvent
 * @uses \OCA\OpenRegister\Kernel\Contracts\ObjectRef
 * @uses \OCA\OpenRegister\Service\Object\ObjectEventGate
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Event\ObjectUpdatedEvent
 */
class DeferredObjectEventJobGoldenTest extends TestCase {

	/**
	 * The collaborators, keyed by the type the job asks for.
	 *
	 * @var array<string, object>
	 */
	private array $deps = [];

	/**
	 * Every recorded call, in order.
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * Whether each dispatched event said it was quiet, in order.
	 *
	 * @var list<bool>
	 */
	private array $quietFlags = [];

	/**
	 * The object the mapper returns, or null to throw.
	 *
	 * @var ObjectEntity|null
	 */
	private ?ObjectEntity $object = null;

	/**
	 * Kept states by snapshot id.
	 *
	 * @var array<int, ObjectEntity>
	 */
	private array $kept = [];

	protected function setUp(): void {
		parent::setUp();

		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid) use ($alice): ?IUser {
				$this->calls[] = ['getUser', $uid];
				if ($uid === 'alice') {
					return $alice;
				}

				return null;
			}
		);

		$session = $this->createMock(IUserSession::class);
		$session->method('setUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->calls[] = ['setUser', $user?->getUID()];
			}
		);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			function (string|int $id, ...$rest): Register {
				$this->calls[] = ['findRegister', $id, $rest];
				$register = new Register();
				$register->setId((int)$id);
				return $register;
			}
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			function (string|int $id, ...$rest): Schema {
				$this->calls[] = ['findSchema', $id, $rest];
				$schema = new Schema();
				$schema->setId((int)$id);
				return $schema;
			}
		);

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('find')->willReturnCallback(
			function (string|int $identifier, ?Register $register, ?Schema $schema, bool $includeDeleted, bool $_rbac, bool $_multitenancy): ObjectEntity {
				$this->calls[] = ['findObject', $identifier, $register?->getId(), $schema?->getId(), $includeDeleted, $_rbac, $_multitenancy];
				if ($this->object === null) {
					throw new \RuntimeException('gone');
				}

				return $this->object;
			}
		);

		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				if (method_exists($event, 'isQuiet') === true) {
					$this->quietFlags[] = $event->isQuiet();
				}

				if ($event instanceof ObjectUpdatedEvent) {
					$this->calls[] = ['dispatch', $event::class, $event->getNewObject() === $this->object, $event->getOldObject()?->getUuid()];
					return;
				}

				$this->calls[] = ['dispatch', $event::class, method_exists($event, 'getObject') === true && $event->getObject() === $this->object];
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				unset($context['line'], $context['file']);
				$this->calls[] = ['warning', $message, $context];
			}
		);

		$snapshots = $this->createMock(DeferredEventSnapshots::class);
		$snapshots->method('take')->willReturnCallback(
			function (int $snapshotId): ?ObjectEntity {
				$this->calls[] = ['take', $snapshotId];
				$kept = ($this->kept[$snapshotId] ?? null);
				unset($this->kept[$snapshotId]);
				return $kept;
			}
		);

		$this->deps = [
			DeferredEventSnapshots::class  => $snapshots,
			ITimeFactory::class            => $this->createMock(ITimeFactory::class),
			MagicMapperInterface::class    => $objects,
			RegisterMapperInterface::class => $registers,
			SchemaMapperInterface::class   => $schemas,
			SchemaCatalogInterface::class  => new SchemaCatalog($registers, $schemas, $objects),
			IEventDispatcher::class        => $events,
			IUserSession::class            => $session,
			IUserManager::class            => $users,
			LoggerInterface::class         => $logger,
		];

		$this->object = new ObjectEntity();
		$this->object->setUuid('u-1');
	}//end setUp()

	/**
	 * Build a class from the collaborator map, constructing any type the map
	 * lacks from its own constructor.
	 *
	 * @param string $class The class to build.
	 *
	 * @return object
	 */
	private function build(string $class): object {
		if (isset($this->deps[$class]) === true) {
			return $this->deps[$class];
		}

		$reflection = new ReflectionClass($class);
		$args       = [];
		foreach (($reflection->getConstructor()?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type, $class.'::'.$parameter->getName());
			$args[] = $this->build($type->getName());
		}

		return $reflection->newInstanceArgs($args);
	}//end build()

	/**
	 * Run the job once.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 */
	private function runJob(mixed $argument): void {
		$job = $this->build(DeferredObjectEventJob::class);
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	public function testMissingUuidDoesNothing(): void {
		$this->runJob(['registerId' => 1, 'user' => 'alice']);
		$this->runJob(null);

		$this->assertSame([], $this->calls);
	}//end testMissingUuidDoesNothing()

	public function testCreatedEventIsDispatchedAsTheActingUser(): void {
		$this->runJob(['uuid' => 'u-1', 'registerId' => '4', 'schemaId' => 7, 'user' => 'alice']);

		$this->assertSame(
			[
				['getUser', 'alice'],
				['setUser', 'alice'],
				['findRegister', 4, [true, true]],
				['findSchema', 7, [[], true, true]],
				['findObject', 'u-1', 4, 7, false, false, false],
				['dispatch', ObjectCreatedEvent::class, true],
				['setUser', null],
			],
			$this->calls
		);
	}//end testCreatedEventIsDispatchedAsTheActingUser()

	public function testDraftDispatchesTheDraftEvent(): void {
		$this->object->setStatus(ObjectEntity::STATUS_DRAFT);
		$this->runJob(['uuid' => 'u-1', 'user' => 'alice']);

		$this->assertContains(['dispatch', DraftCreatedEvent::class, true], $this->calls);
	}//end testDraftDispatchesTheDraftEvent()

	public function testWithoutAnActingUserItWarnsAndStillDispatches(): void {
		$this->runJob(['uuid' => 'u-1', 'user' => 'nobody']);
		$this->runJob(['uuid' => 'u-1']);

		$warning = '[DeferredObjectEventJob] No acting user for u-1; listeners that read organisation-scoped data will see nothing.';
		$this->assertSame(
			[
				['getUser', 'nobody'],
				['warning', $warning, ['uuid' => 'u-1', 'uid' => 'nobody']],
				['findObject', 'u-1', null, null, false, false, false],
				['dispatch', ObjectCreatedEvent::class, true],
				['warning', $warning, ['uuid' => 'u-1', 'uid' => '']],
				['findObject', 'u-1', null, null, false, false, false],
				['dispatch', ObjectCreatedEvent::class, true],
			],
			$this->calls
		);
	}//end testWithoutAnActingUserItWarnsAndStillDispatches()

	public function testAVanishedObjectWarnsAndRestoresTheSession(): void {
		$this->object = null;
		$this->runJob(['uuid' => 'u-9', 'user' => 'alice']);

		$this->assertSame(
			[
				['getUser', 'alice'],
				['setUser', 'alice'],
				['findObject', 'u-9', null, null, false, false, false],
				['warning', '[DeferredObjectEventJob] Could not dispatch deferred event for u-9: gone', ['uuid' => 'u-9']],
				['setUser', null],
			],
			$this->calls
		);
	}//end testAVanishedObjectWarnsAndRestoresTheSession()
	public function testUpdatedEventCarriesTheKeptOldObject(): void {
		$old = new ObjectEntity();
		$old->setUuid('u-1-old');
		$this->kept[12] = $old;

		$this->runJob(['uuid' => 'u-1', 'registerId' => 4, 'schemaId' => 7, 'action' => 'updated', 'snapshot' => 12, 'user' => 'alice']);

		$this->assertSame(
			[
				['getUser', 'alice'],
				['setUser', 'alice'],
				['take', 12],
				['findRegister', 4, [true, true]],
				['findSchema', 7, [[], true, true]],
				['findObject', 'u-1', 4, 7, true, false, false],
				['dispatch', ObjectUpdatedEvent::class, true, 'u-1-old'],
				['setUser', null],
			],
			$this->calls
		);
	}//end testUpdatedEventCarriesTheKeptOldObject()

	public function testAnUpdateWithoutItsKeptStateDispatchesNothing(): void {
		$this->runJob(['uuid' => 'u-1', 'action' => 'updated', 'snapshot' => 99, 'user' => 'alice']);

		$this->assertSame(
			[
				['getUser', 'alice'],
				['setUser', 'alice'],
				['take', 99],
				[
					'warning',
					'[DeferredObjectEventJob] Could not dispatch deferred event for u-1: the state before the update is not kept (snapshot 99)',
					['uuid' => 'u-1'],
				],
				['setUser', null],
			],
			$this->calls
		);
	}//end testAnUpdateWithoutItsKeptStateDispatchesNothing()

	public function testDeletedEventCarriesTheKeptObjectWithoutAReRead(): void {
		$this->object = null;
		$gone = new ObjectEntity();
		$gone->setUuid('u-2');
		$this->kept[5] = $gone;
		$this->object = $gone;

		$this->runJob(['uuid' => 'u-2', 'registerId' => 4, 'schemaId' => 7, 'action' => 'deleted', 'snapshot' => 5, 'user' => 'alice']);

		$this->assertSame(
			[
				['getUser', 'alice'],
				['setUser', 'alice'],
				['take', 5],
				['dispatch', ObjectDeletedEvent::class, true],
				['setUser', null],
			],
			$this->calls
		);
	}//end testDeletedEventCarriesTheKeptObjectWithoutAReRead()

	/**
	 * A delete whose kept state is gone dispatches nothing and says which snapshot was missing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	public function testADeleteWithoutItsKeptStateDispatchesNothing(): void {
		$this->runJob(['uuid' => 'u-3', 'action' => 'deleted', 'snapshot' => 77, 'user' => 'alice']);

		$this->assertSame(
			[
				['getUser', 'alice'],
				['setUser', 'alice'],
				['take', 77],
				[
					'warning',
					'[DeferredObjectEventJob] Could not dispatch deferred event for u-3: the deleted object is not kept (snapshot 77)',
					['uuid' => 'u-3'],
				],
				['setUser', null],
			],
			$this->calls
		);
	}//end testADeleteWithoutItsKeptStateDispatchesNothing()

	/**
	 * Spec scenario: a deferred quiet write's job re-dispatches its event quiet; a job without the flag does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function testAQuietJobDispatchesAQuietEvent(): void {
		$this->runJob(['uuid' => 'u-1', 'user' => 'alice', 'quiet' => true]);
		$this->runJob(['uuid' => 'u-1', 'user' => 'alice']);

		$this->assertSame([true, false], $this->quietFlags);
		$this->assertSame(2, count(array_filter($this->calls, static fn (array $call): bool => $call === ['dispatch', ObjectCreatedEvent::class, true])));
	}//end testAQuietJobDispatchesAQuietEvent()
}//end class
