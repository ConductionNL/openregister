<?php

/**
 * PermissionHandler custom-scope event dispatch tests.
 *
 * Verifies that non-canonical action verbs route through the
 * `CustomScopeEvaluatingEvent` listener-driven dispatch (rbac-scopes
 * change, decision 2026-05-02 option A) and that canonical actions
 * skip the event entirely.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-custom-non-canonical-action-verbs-must-be-resolvable-via-a-voting-event-pair
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\CustomScopeEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @coversDefaultClass \OCA\OpenRegister\Service\Object\PermissionHandler
 */
class PermissionHandlerCustomScopeTest extends TestCase {

	private PermissionHandler $handler;

	private IUserSession&MockObject $userSession;

	private IUserManager&MockObject $userManager;

	private IGroupManager&MockObject $groupManager;

	private SchemaMapper&MockObject $schemaMapper;

	private MagicMapper&MockObject $objectEntityMapper;

	private ConditionMatcher&MockObject $conditionMatcher;

	private LoggerInterface&MockObject $logger;

	private ContainerInterface&MockObject $container;

	private IEventDispatcher&MockObject $eventDispatcher;

	protected function setUp(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->conditionMatcher = $this->createMock(ConditionMatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		// These schemas legitimately belong to no register, so the register
		// cascade finds nothing and authorization resolves to "none configured".
		// The container MUST be wired: an unconfigured mock returns null, and
		// calling a method on null is an ERROR the resolver now (correctly)
		// treats as unresolvable -> deny, which would mask what these tests are
		// actually about (custom-scope listener voting).
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturn(null);
		$this->container->method('get')
			->with(RegisterMapperInterface::class)
			->willReturn($registerMapper);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(true);

		$this->handler = \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			$this->userSession,
			$this->userManager,
			$this->groupManager,
			$this->schemaMapper,
			$this->objectEntityMapper,
			$this->conditionMatcher,
			$appConfig,
			$this->logger,
			$this->container,
			$this->eventDispatcher
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar-1');
		$user->method('getDisplayName')->willReturn('Behandelaar 1');
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn(['behandelaar']);
	}//end setUp()

	public function testListenerVotingAllowGrantsCustomAction(): void {
		$schema = $this->createSchema(id: 1, authorization: null);

		$dispatched = [];
		$this->eventDispatcher->method('dispatchTyped')
			->willReturnCallback(
				function ($event) use (&$dispatched) {
					$dispatched[] = $event;
					if ($event instanceof CustomScopeEvaluatingEvent) {
						$event->allow();
					}
				}
			);

		$verdict = $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'besluit_nemen'))
				->askedBy(userId: 'behandelaar-1', objectOwner: null)
		);

		$this->assertTrue($verdict, 'listener allow MUST grant the custom action');
		$this->assertCount(1, self::eventsOfType($dispatched, CustomScopeEvaluatingEvent::class), 'the evaluating event MUST fire');
		$this->assertCount(1, self::eventsOfType($dispatched, CustomScopeEvaluatedEvent::class), 'the paired telemetry event MUST fire');
		// Read by TYPE, not by position. The handler dispatches a third event on
		// this path since the permission catalogue landed (an app declares its
		// verbs before one of them can be decided), and a test that indexed
		// $dispatched[1] was asserting about dispatch ORDER while claiming to
		// assert about the telemetry event.
		$evaluating = self::eventsOfType($dispatched, CustomScopeEvaluatingEvent::class)[0];
		$evaluated = self::eventsOfType($dispatched, CustomScopeEvaluatedEvent::class)[0];
		$this->assertSame('besluit_nemen', $evaluating->getAction());
		$this->assertSame(['behandelaar'], $evaluating->getUserGroups());
		$this->assertTrue($evaluated->getVerdict());
		$this->assertTrue($evaluated->isFromListener());
	}//end testListenerVotingAllowGrantsCustomAction()

	public function testListenerVotingDenyRejectsCustomAction(): void {
		$schema = $this->createSchema(id: 1, authorization: null);

		$dispatched = [];
		$this->eventDispatcher->method('dispatchTyped')
			->willReturnCallback(
				function ($event) use (&$dispatched) {
					$dispatched[] = $event;
					if ($event instanceof CustomScopeEvaluatingEvent) {
						$event->deny();
					}
				}
			);

		$verdict = $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'besluit_nemen'))
				->askedBy(userId: 'behandelaar-1', objectOwner: null)
		);

		$this->assertFalse($verdict, 'listener deny MUST reject the custom action');
		$this->assertCount(
			1,
			self::eventsOfType($dispatched, CustomScopeEvaluatedEvent::class),
			'paired telemetry event MUST fire on deny too'
		);
		$evaluated = self::eventsOfType($dispatched, CustomScopeEvaluatedEvent::class)[0];
		$this->assertFalse($evaluated->getVerdict());
		$this->assertTrue($evaluated->isFromListener());
	}//end testListenerVotingDenyRejectsCustomAction()

	public function testFirstVerdictWinsRegardlessOfRegistrationOrder(): void {
		$schema = $this->createSchema(id: 1, authorization: null);

		// Two listeners: first allows, second tries to deny. The
		// first verdict MUST win — `allow()`/`deny()` are no-ops once
		// a verdict has been set.
		$this->eventDispatcher->method('dispatchTyped')
			->willReturnCallback(
				function ($event) {
					if ($event instanceof CustomScopeEvaluatingEvent) {
						$event->allow();
						$event->deny();
						// MUST be a no-op.
					}
				}
			);

		$verdict = $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'besluit_nemen'))
				->askedBy(userId: 'behandelaar-1', objectOwner: null)
		);

		$this->assertTrue(
			$verdict,
			'first verdict (allow) MUST win even if a later listener calls deny()'
		);
	}//end testFirstVerdictWinsRegardlessOfRegistrationOrder()

	public function testNoListenerVoteFallsThroughToStandardChain(): void {
		// Schema with an explicit empty rule list for the custom
		// action — the standard chain returns false because the rule
		// list exists but contains no group entries that match the
		// user. This is the canonical "no listener voted, no static
		// rule matched, so deny" outcome.
		$schema = $this->createSchema(
			id: 1,
			authorization: ['besluit_nemen' => []]
		);

		$dispatched = [];
		$this->eventDispatcher->method('dispatchTyped')
			->willReturnCallback(
				function ($event) use (&$dispatched) {
					$dispatched[] = $event;
					// No vote — listener observes but does not decide.
				}
			);

		$verdict = $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'besluit_nemen'))
				->askedBy(userId: 'behandelaar-1', objectOwner: null)
		);

		$this->assertFalse($verdict, 'standard chain MUST decide when no listener votes');
		$this->assertCount(1, self::eventsOfType($dispatched, CustomScopeEvaluatingEvent::class));
		$this->assertCount(
			0,
			self::eventsOfType($dispatched, CustomScopeEvaluatedEvent::class),
			'the paired telemetry event MUST NOT fire when no listener votes'
		);
		$this->assertInstanceOf(CustomScopeEvaluatingEvent::class, $dispatched[0]);
	}//end testNoListenerVoteFallsThroughToStandardChain()

	/**
	 * #4034: a verb the schema declares is answered by its own group list, without widening `read`.
	 *
	 * integriq's case: "may this account query this connector?" is a different
	 * question from "may it read the row that holds the connector's keys".
	 */
	public function testSchemaDeclaredVerbIsAnsweredByItsOwnGroupList(): void {
		$schema = $this->createSchema(id: 1, authorization: ['read' => ['admin'], 'query' => ['behandelaar']]);
		$schema->setConfiguration(['x-openregister-action' => ['query' => ['name' => 'Query', 'description' => 'Query this connector']]]);
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(static function ($event): void {
		});

		$ask = static fn (string $action): PermissionAsk => (new PermissionAsk(schema: $schema, action: $action))
			->askedBy(userId: 'behandelaar-1', objectOwner: 'someone-else');

		$this->assertTrue($this->handler->hasPermission(ask: $ask('query')), 'the declared verb grants its group');
		$this->handler->clearPermissionCache();
		$this->assertFalse($this->handler->hasPermission(ask: $ask('read')), 'granting query does not grant read');
	}//end testSchemaDeclaredVerbIsAnsweredByItsOwnGroupList()

	/**
	 * #4034: a declared verb whose group list leaves the caller out is refused.
	 */
	public function testSchemaDeclaredVerbRefusesAGroupItDoesNotName(): void {
		$schema = $this->createSchema(id: 1, authorization: ['read' => ['admin'], 'query' => ['brp-beheer']]);
		$schema->setConfiguration(['x-openregister-action' => ['query' => ['name' => 'Query', 'description' => 'Query this connector']]]);
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(static function ($event): void {
		});

		$verdict = $this->handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'query'))
				->askedBy(userId: 'behandelaar-1', objectOwner: 'someone-else')
		);

		$this->assertFalse($verdict, 'a group the verb does not name is refused');
	}//end testSchemaDeclaredVerbRefusesAGroupItDoesNotName()

	/**
	 * #4034: the verb can sit on one object's own block, so the answer is per object.
	 */
	public function testSchemaDeclaredVerbOnAnObjectBlockIsAnsweredPerObject(): void {
		$schema = $this->createSchema(id: 1, authorization: ['read' => ['admin']]);
		$schema->setConfiguration(['x-openregister-action' => ['query' => ['name' => 'Query', 'description' => 'Query this connector']]]);
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(static function ($event): void {
		});

		$granted = new ObjectEntity();
		$granted->setUuid('00000000-0000-0000-0000-0000000000a1');
		$granted->setAuthorization(['query' => ['behandelaar']]);
		$other = new ObjectEntity();
		$other->setUuid('00000000-0000-0000-0000-0000000000a2');
		$other->setAuthorization(['query' => ['brp-beheer']]);

		$ask = static fn (ObjectEntity $object): PermissionAsk => (new PermissionAsk(schema: $schema, action: 'query'))
			->askedBy(userId: 'behandelaar-1', objectOwner: 'someone-else')
			->about(object: $object, register: null);

		$this->assertTrue($this->handler->hasPermission(ask: $ask($granted)), 'the object naming the group admits it');
		$this->handler->clearPermissionCache();
		$this->assertFalse($this->handler->hasPermission(ask: $ask($other)), 'the object naming another group refuses it');
	}//end testSchemaDeclaredVerbOnAnObjectBlockIsAnsweredPerObject()

	public function testCanonicalActionsSkipEventDispatch(): void {
		$schema = $this->createSchema(id: 1, authorization: null);

		$dispatched = [];
		$this->eventDispatcher->method('dispatchTyped')
			->willReturnCallback(
				function ($event) use (&$dispatched) {
					$dispatched[] = $event;
				}
			);

		// Each of the canonical 5 actions MUST NOT trip the event dispatch.
		foreach (['read', 'create', 'update', 'delete', 'list'] as $action) {
			$this->handler->clearPermissionCache();
			$this->handler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: $action))
					->askedBy(userId: 'behandelaar-1', objectOwner: null)
			);
		}

		$this->assertCount(
			0,
			self::eventsOfType($dispatched, CustomScopeEvaluatingEvent::class),
			'canonical actions MUST NOT dispatch CustomScopeEvaluatingEvent'
		);
	}//end testCanonicalActionsSkipEventDispatch()

	/**
	 * Filter captured events by type.
	 *
	 * These assertions used to count EVERY dispatch as a proxy for "which
	 * events fired". That reads as a stricter test than it is: it passes only
	 * while this handler dispatches nothing else, so adding an unrelated event
	 * breaks four tests that have no opinion about it — and, worse, a genuinely
	 * missing event could be masked by an unrelated extra one. Asserting the
	 * type says what each test actually means.
	 *
	 * @param array<int, object> $dispatched The captured events.
	 * @param class-string       $type       The event class to keep.
	 *
	 * @return array<int, object> The events of that type.
	 */
	private static function eventsOfType(array $dispatched, string $type): array {
		return array_values(
			array_filter($dispatched, static fn ($event): bool => $event instanceof $type)
		);
	}//end eventsOfType()

	private function createSchema(int $id, ?array $authorization): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setAuthorization($authorization);
		$schema->setTitle('Test Schema ' . $id);
		return $schema;
	}//end createSchema()
}//end class
