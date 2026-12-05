<?php

/**
 * Unit tests for the collection hint of an open object and the targeted batch flush.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Listener\Support\CollectionHint;
use OCA\OpenRegister\Listener\Support\NotifyPushPlatform;
use OCA\OpenRegister\Listener\Support\PushSlugResolver;
use OCA\OpenRegister\Listener\Support\RecentlyActiveUsers;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * notify_push refuses a custom message without a user, so a hint that names no
 * reader groups goes to each recently active user, never user-less.
 *
 * @spec openspec/changes/dashboard-live-updates/specs/realtime-updates/spec.md
 */
class NotifyPushOpenCollectionHintTest extends TestCase {

	/**
	 * Recorded pushes.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	public array $pushes = [];

	/**
	 * Reset static state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		NotifyPushListener::resetStaticState();
	}//end setUp()

	/**
	 * Reset static state after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		NotifyPushListener::resetStaticState();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A queue that records each push.
	 *
	 * @return object
	 */
	private function queue(): object {
		$test = $this;
		return new class($test) {
			/**
			 * Constructor.
			 *
			 * @param NotifyPushOpenCollectionHintTest $test The recording test.
			 */
			public function __construct(private NotifyPushOpenCollectionHintTest $test) {
			}//end __construct()

			/**
			 * Record one push.
			 *
			 * @param string               $type    Push type.
			 * @param array<string, mixed> $message Push message.
			 *
			 * @return void
			 */
			public function push(string $type, array $message): void {
				$this->test->pushes[] = [$type, $message];
			}//end push()
		};
	}//end queue()

	/**
	 * An audience that answers with the given users.
	 *
	 * @param array<string> $users The users.
	 *
	 * @return RecentlyActiveUsers
	 */
	private function audience(array $users): RecentlyActiveUsers {
		$audience = $this->createMock(RecentlyActiveUsers::class);
		$audience->method('userIds')->willReturn($users);
		return $audience;
	}//end audience()

	/**
	 * A listener whose object has no resolved readers.
	 *
	 * @param bool                     $open     Whether the schema names no reader groups.
	 * @param RecentlyActiveUsers|null $audience The hint audience.
	 * @param array<string>            $readers  The resolved readers.
	 *
	 * @return NotifyPushListener
	 */
	private function listener(bool $open, ?RecentlyActiveUsers $audience, array $readers=[]): NotifyPushListener {
		$queue     = $this->queue();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($queue);

		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('getReadableByUsers')->willReturn($readers);
		$permissions->method('readsAreOpen')->willReturn($open);

		$register = $this->getMockBuilder(Register::class)->addMethods(['getSlug'])->getMock();
		$register->method('getSlug')->willReturn('zaken');
		$schema = $this->getMockBuilder(Schema::class)->addMethods(['getSlug'])->getMock();
		$schema->method('getSlug')->willReturn('meldingen');
		$registerMapper = $this->createMock(RegisterMapperInterface::class);
		$registerMapper->method('find')->willReturn($register);
		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->method('find')->willReturn($schema);

		return new NotifyPushListener(
			new NotifyPushPlatform(
				$this->createMock(LoggerInterface::class),
				$container,
				$this->createMock(IAppConfig::class),
				new CollectionHint($audience)
			),
			$permissions,
			new PushSlugResolver($registerMapper, $schemaMapper)
		);
	}//end listener()

	/**
	 * An object in register 7, schema 9.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('7');
		$object->setSchema('9');
		$object->setVersion('1.0.0');
		return $object;
	}//end object()

	/**
	 * One hint push.
	 *
	 * @param string $user   Recipient.
	 * @param string $action Action.
	 *
	 * @return array{0: string, 1: array<string, mixed>}
	 */
	private function hint(string $user, string $action): array {
		return [
			'notify_custom',
			[
				'user' => $user,
				'message' => 'or-collection-zaken-meldingen',
				'body' => ['action' => $action, 'register' => 'zaken', 'schema' => 'meldingen'],
			],
		];
	}//end hint()

	/**
	 * A create in an open schema hints the collection to each recently active user, without the object.
	 *
	 * @return void
	 */
	public function testCreateInOpenSchemaHintsEachActiveUser(): void {
		$this->listener(open: true, audience: $this->audience(['alice', 'bob']))->handle(new ObjectCreatedEvent($this->object()));

		$this->assertSame([$this->hint('alice', 'create'), $this->hint('bob', 'create')], $this->pushes);
	}//end testCreateInOpenSchemaHintsEachActiveUser()

	/**
	 * A delete in an open schema hints the collection too.
	 *
	 * @return void
	 */
	public function testDeleteInOpenSchemaHints(): void {
		$this->listener(open: true, audience: $this->audience(['alice']))->handle(new ObjectDeletedEvent($this->object()));

		$this->assertSame([$this->hint('alice', 'delete')], $this->pushes);
	}//end testDeleteInOpenSchemaHints()

	/**
	 * An update in an open schema has no collection channel, so nothing is sent.
	 *
	 * @return void
	 */
	public function testUpdateInOpenSchemaSendsNothing(): void {
		$this->listener(open: true, audience: $this->audience(['alice']))->handle(
			new ObjectUpdatedEvent($this->object(), $this->object())
		);

		$this->assertSame([], $this->pushes);
	}//end testUpdateInOpenSchemaSendsNothing()

	/**
	 * A soft delete (an update that sets `deleted`) leaves the collection.
	 *
	 * @return void
	 */
	public function testSoftDeleteHintsADelete(): void {
		$deleted = $this->object();
		$deleted->setDeleted(['deletedAt' => '2026-12-05T16:00:00+00:00', 'deletedBy' => 'alice']);

		$this->listener(open: true, audience: $this->audience(['alice']))->handle(new ObjectUpdatedEvent($deleted, $this->object()));

		$this->assertSame([$this->hint('alice', 'delete')], $this->pushes);
	}//end testSoftDeleteHintsADelete()

	/**
	 * A restore (an update that clears `deleted`) joins the collection again.
	 *
	 * @return void
	 */
	public function testRestoreHintsACreate(): void {
		$deleted = $this->object();
		$deleted->setDeleted(['deletedAt' => '2026-12-05T16:00:00+00:00']);

		$this->listener(open: true, audience: $this->audience(['alice']))->handle(new ObjectUpdatedEvent($this->object(), $deleted));

		$this->assertSame([$this->hint('alice', 'create')], $this->pushes);
	}//end testRestoreHintsACreate()

	/**
	 * A soft delete of a restricted object reaches its readers as a delete on both channels.
	 *
	 * @return void
	 */
	public function testSoftDeleteOfARestrictedObjectReachesReadersAsADelete(): void {
		$deleted = $this->object();
		$deleted->setDeleted(['deletedAt' => '2026-12-05T16:00:00+00:00']);

		$this->listener(open: false, audience: null, readers: ['carol'])->handle(new ObjectUpdatedEvent($deleted, $this->object()));

		$this->assertSame(['or-object-obj-1', 'or-collection-zaken-meldingen'], array_map(static fn (array $push): string => $push[1]['message'], $this->pushes));
		$this->assertSame('delete', $this->pushes[0][1]['body']['action']);
	}//end testSoftDeleteOfARestrictedObjectReachesReadersAsADelete()

	/**
	 * An empty reader list that is not open (missing schema, unresolvable rule) stays silent.
	 *
	 * @return void
	 */
	public function testEmptyReadersThatAreNotOpenStaySilent(): void {
		$this->listener(open: false, audience: $this->audience(['alice']))->handle(new ObjectCreatedEvent($this->object()));

		$this->assertSame([], $this->pushes);
	}//end testEmptyReadersThatAreNotOpenStaySilent()

	/**
	 * Without an audience an open object sends nothing, as before.
	 *
	 * @return void
	 */
	public function testNoAudienceSendsNothing(): void {
		$this->listener(open: true, audience: null)->handle(new ObjectCreatedEvent($this->object()));

		$this->assertSame([], $this->pushes);
	}//end testNoAudienceSendsNothing()

	/**
	 * Resolved readers keep their own targeted pushes; the audience is not asked.
	 *
	 * @return void
	 */
	public function testResolvedReadersIgnoreTheAudience(): void {
		$audience = $this->createMock(RecentlyActiveUsers::class);
		$audience->expects($this->never())->method('userIds');

		$this->listener(open: false, audience: $audience, readers: ['carol'])->handle(new ObjectCreatedEvent($this->object()));

		$this->assertCount(2, $this->pushes);
		$this->assertSame('carol', $this->pushes[0][1]['user']);
		$this->assertSame('or-object-obj-1', $this->pushes[0][1]['message']);
	}//end testResolvedReadersIgnoreTheAudience()

	/**
	 * The batch flush sends one message per audience user, each carrying the user.
	 *
	 * @return void
	 */
	public function testBatchFlushTargetsEachAudienceUser(): void {
		NotifyPushListener::addBatchedCollection(registerSlug: 'zaken', schemaSlug: 'meldingen');

		(new NotifyPushBatch(new CollectionHint($this->audience(['alice', 'bob']))))->flushBatch(queue: $this->queue());

		$this->assertSame([$this->hint('alice', 'batch'), $this->hint('bob', 'batch')], $this->pushes);
		$this->assertFalse(NotifyPushListener::hasBatchedCollections());
	}//end testBatchFlushTargetsEachAudienceUser()

	/**
	 * Without an audience the flush keeps the user-less push per pair.
	 *
	 * @return void
	 */
	public function testBatchFlushWithoutAudienceKeepsTheUserlessPush(): void {
		NotifyPushListener::addBatchedCollection(registerSlug: 'zaken', schemaSlug: 'meldingen');

		(new NotifyPushBatch())->flushBatch(queue: $this->queue());

		$this->assertSame(
			[['notify_custom', ['message' => 'or-collection-zaken-meldingen', 'body' => ['action' => 'batch', 'register' => 'zaken', 'schema' => 'meldingen']]]],
			$this->pushes
		);
	}//end testBatchFlushWithoutAudienceKeepsTheUserlessPush()

	/**
	 * The audience reads distinct users of recently used session tokens, most recent first.
	 *
	 * @return void
	 */
	public function testAudienceReadsRecentSessionUsers(): void {
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(['uid' => 'alice', 'seen' => 20], ['uid' => 'bob', 'seen' => 10], false);

		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$func = $this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class);
		$func->method('max')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IQueryFunction::class));
		$query = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		foreach (['select', 'selectAlias', 'from', 'where', 'groupBy', 'orderBy', 'setMaxResults'] as $method) {
			$query->method($method)->willReturnSelf();
		}

		$query->method('expr')->willReturn($expr);
		$query->method('func')->willReturn($func);
		$query->expects($this->once())->method('from')->with('authtoken')->willReturnSelf();
		$query->expects($this->once())->method('setMaxResults')->with(RecentlyActiveUsers::MAX_USERS)->willReturnSelf();
		$query->expects($this->once())->method('createNamedParameter')->with(100000 - RecentlyActiveUsers::WINDOW_SECONDS)->willReturn(':since');
		$query->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(100000);

		$this->assertSame(['alice', 'bob'], (new RecentlyActiveUsers($db, $time, $this->createMock(LoggerInterface::class)))->userIds());
	}//end testAudienceReadsRecentSessionUsers()

	/**
	 * A failing session read gives an empty audience, never an exception.
	 *
	 * @return void
	 */
	public function testAudienceSoftFails(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('db down'));

		$audience = new RecentlyActiveUsers($db, $this->createMock(ITimeFactory::class), $this->createMock(LoggerInterface::class));

		$this->assertSame([], $audience->userIds());
	}//end testAudienceSoftFails()
}//end class
