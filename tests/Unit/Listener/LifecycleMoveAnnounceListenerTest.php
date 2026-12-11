<?php

/**
 * A plain save along a declared transition fires ObjectTransitionedEvent once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\LifecycleEditReader;
use OCA\OpenRegister\Listener\LifecycleMoveAnnounceListener;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer;
use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The scenarios of the requirement "A committed move fires the transitioned event, whoever wrote it".
 */
class LifecycleMoveAnnounceListenerTest extends TestCase {

	/**
	 * Every event the dispatcher was handed.
	 *
	 * @var list<Event>
	 */
	private array $dispatched = [];

	/**
	 * The shared action context, so a test can declare a move as the engine does.
	 *
	 * @var LifecycleActionContext
	 */
	private LifecycleActionContext $context;

	/**
	 * Fresh context and event list per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->context = new LifecycleActionContext();
		$this->dispatched = [];
	}//end setUp()

	/**
	 * The listener over a schema whose lifecycle lists `start` from a to b.
	 *
	 * @param array<string, mixed>|null $annotation The lifecycle block; null for the default.
	 * @param LoggerInterface|null      $logger     The logger.
	 * @param bool                      $throws     Whether the dispatcher throws, as a failing listener would.
	 * @param string|null               $applying   The automatic transition the pass is applying.
	 *
	 * @return LifecycleMoveAnnounceListener
	 */
	private function listener(?array $annotation = null, ?LoggerInterface $logger = null, bool $throws = false, ?string $applying = null): LifecycleMoveAnnounceListener {
		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-lifecycle' => $annotation ?? [
				'field' => 'status',
				'transitions' => [
					'start' => ['from' => ['a'], 'to' => 'b'],
					'finish' => ['from' => ['b'], 'to' => 'c'],
				],
			],
		]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$logger ??= $this->createMock(LoggerInterface::class);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use ($throws): void {
				$this->dispatched[] = $event;
				if ($throws === true) {
					throw new RuntimeException('listener failed');
				}
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$pass = $this->createMock(AutoTransitionPass::class);
		$pass->method('applyingAction')->willReturn($applying);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('no');

		return new LifecycleMoveAnnounceListener(
			new LifecycleEditReader(new SchemaReading($schemas, $logger), new LifecycleTransitionResolver($this->context)),
			new TransitionAnnouncer(
				eventDispatcher: $dispatcher,
				userSession: $session,
				writeBoundary: new LifecycleWriteBoundary($this->context, $pass),
				scope: new TransitionEventScope($this->createMock(RegisterMapperInterface::class), $schemas, $appConfig, $logger),
				logger: $logger
			)
		);
	}//end listener()

	/**
	 * Object u-1 of register 3, schema 7, with the given status.
	 *
	 * @param mixed                $status The lifecycle value.
	 * @param array<string, mixed> $extra  Other properties.
	 *
	 * @return ObjectEntity
	 */
	private static function object(mixed $status, array $extra = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister('3');
		$object->setSchema('7');
		$object->setObject(array_merge($extra, ['status' => $status]));

		return $object;
	}//end object()

	/**
	 * The transitioned events dispatched.
	 *
	 * @return list<ObjectTransitionedEvent>
	 */
	private function transitioned(): array {
		return array_values(array_filter($this->dispatched, static fn (Event $e): bool => $e instanceof ObjectTransitionedEvent));
	}//end transitioned()

	/**
	 * A plain save from a to b fires one event naming `start`, a, b, the user and a manual move.
	 *
	 * @return void
	 */
	public function testAPlainSaveAlongAnEdgeFiresTheEvent(): void {
		$this->listener()->handle(new ObjectUpdatedEvent(self::object('b'), self::object('a')));

		$events = $this->transitioned();
		$this->assertCount(1, $events);
		$this->assertSame(['start', 'a', 'b', 'jan', false, '3', '7'], [
			$events[0]->getAction(),
			$events[0]->getFrom(),
			$events[0]->getTo(),
			$events[0]->getUserId(),
			$events[0]->isAutomatic(),
			$events[0]->getRegister(),
			$events[0]->getSchema(),
		]);
		$this->assertSame('u-1', $events[0]->getObject()->getUuid());
	}//end testAPlainSaveAlongAnEdgeFiresTheEvent()

	/**
	 * A save the engine named is left to the engine, which announces it itself: once in all.
	 *
	 * @return void
	 */
	public function testAMoveThroughTheEngineIsNotAnnouncedTwice(): void {
		$this->context->declare(uuid: 'u-1', action: 'start');
		try {
			$this->listener()->handle(new ObjectUpdatedEvent(self::object('b'), self::object('a')));
		} finally {
			$this->context->release(uuid: 'u-1');
		}

		$this->assertSame([], $this->transitioned());
	}//end testAMoveThroughTheEngineIsNotAnnouncedTwice()

	/**
	 * A save that leaves the state as it was fires nothing.
	 *
	 * @return void
	 */
	public function testASaveThatDoesNotMoveTheStateFiresNothing(): void {
		$this->listener()->handle(new ObjectUpdatedEvent(self::object('a', ['title' => 'new']), self::object('a', ['title' => 'old'])));

		$this->assertSame([], $this->dispatched);
	}//end testASaveThatDoesNotMoveTheStateFiresNothing()

	/**
	 * A listener that throws is logged at ERROR with the uuid and the action, and the save stands.
	 *
	 * @return void
	 */
	public function testAListenerThatThrowsIsLoggedAndDoesNotUndoTheMove(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('COMMITTED'),
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'u-1' && $context['action'] === 'start' && $context['exception'] instanceof RuntimeException)
		);
		$saved = self::object('b');

		$this->listener(logger: $logger, throws: true)->handle(new ObjectUpdatedEvent($saved, self::object('a')));

		$this->assertCount(1, $this->transitioned());
		$this->assertSame('b', $saved->getObject()['status']);
	}//end testAListenerThatThrowsIsLoggedAndDoesNotUndoTheMove()

	/**
	 * A move while the pass applies that same action is announced as automatic (D-4).
	 *
	 * @return void
	 */
	public function testAMoveTheAutomaticPassAppliesIsAutomatic(): void {
		$this->listener(applying: 'start')->handle(new ObjectUpdatedEvent(self::object('b'), self::object('a')));

		$this->assertTrue($this->transitioned()[0]->isAutomatic());
	}//end testAMoveTheAutomaticPassAppliesIsAutomatic()

	/**
	 * A move no declared transition allows (only the system can store one) names no action, so nothing fires.
	 *
	 * @return void
	 */
	public function testAMoveNoTransitionMatchesFiresNothing(): void {
		$this->listener()->handle(new ObjectUpdatedEvent(self::object('c'), self::object('a')));

		$this->assertSame([], $this->dispatched);
	}//end testAMoveNoTransitionMatchesFiresNothing()

	/**
	 * A lifecycle without transitions (provider mode, initial-only) has no action to name.
	 *
	 * @return void
	 */
	public function testALifecycleWithoutTransitionsFiresNothing(): void {
		$this->listener(annotation: ['field' => 'status', 'provider' => 'app.lifecycle'])
			->handle(new ObjectUpdatedEvent(self::object('b'), self::object('a')));

		$this->assertSame([], $this->dispatched);
	}//end testALifecycleWithoutTransitionsFiresNothing()

	/**
	 * The system writing declared state (a seed refresh) is not a move.
	 *
	 * @return void
	 */
	public function testWritingDeclaredStateFiresNothing(): void {
		$this->context->enterDeclaredState(uuid: 'u-1');
		try {
			$this->listener()->handle(new ObjectUpdatedEvent(self::object('b'), self::object('a')));
		} finally {
			$this->context->leaveDeclaredState(uuid: 'u-1');
		}

		$this->assertSame([], $this->dispatched);
	}//end testWritingDeclaredStateFiresNothing()

	/**
	 * Without the stored object there is no from state, and another event type is ignored.
	 *
	 * @return void
	 */
	public function testNoStoredObjectOrAnotherEventFiresNothing(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectUpdatedEvent(self::object('b')));
		$listener->handle(new ObjectCreatedEvent(self::object('b')));

		$this->assertSame([], $this->dispatched);
	}//end testNoStoredObjectOrAnotherEventFiresNothing()
}//end class
