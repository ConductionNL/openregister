<?php

/**
 * LifecycleValidationListener runtime-enforcement tests.
 *
 * Exercises the saveObject-path enforcement of `x-openregister-lifecycle`
 * via the `ObjectUpdatingEvent` listener:
 *  - an allowed transition passes (no error, propagation not stopped);
 *  - an illegal transition is rejected (`lifecycle-invalid-transition`);
 *  - a `requires` guard that denies rejects (`lifecycle-guard-denied`),
 *    one that allows passes;
 *  - a declarative `authorization` transition rejects an unauthorized
 *    caller (`lifecycle-transition-unauthorized`) and passes an authorized
 *    one;
 *  - a schema WITHOUT a lifecycle declaration is completely unaffected.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use OCA\OpenRegister\Listener\LifecycleValidationListener;
use OCA\OpenRegister\Service\Lifecycle\LifecycleConditionEvaluator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleConditionReporting;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistry;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IServerContainer;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionAccess;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks;

#[CoversClass(\OCA\OpenRegister\Listener\LifecycleValidationListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleEdit::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleEditReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\LifecycleTransitionAccess::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\ContainerLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleConditionReporting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\SchemaReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionTracer::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
class LifecycleValidationListenerTest extends TestCase {

	/**
	 * The real condition dialect, not a double.
	 *
	 * Which dialect a condition is written in is part of what the save path
	 * decides, so a test that stubbed it would be asserting about a decision
	 * the engine no longer makes.
	 *
	 * @return \OCA\OpenRegister\Service\Rules\ConditionDialect The dialect over the real AST evaluator.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function realConditionDialect(): \OCA\OpenRegister\Service\Rules\ConditionDialect {
		return new \OCA\OpenRegister\Service\Rules\ConditionDialect(
			ast: new \OCA\OpenRegister\Service\Calculation\CalculationEvaluator(
				placeholders: new \OCA\OpenRegister\Search\Service\Search\PlaceholderResolver(
					userSession: $this->createMock(\OCP\IUserSession::class)
				)
			)
		);

	}//end realConditionDialect()


	private SchemaMapper&MockObject $schemaMapper;

	private ContainerInterface&MockObject $guardContainer;

	private LifecycleGuardRegistry $guardRegistry;

	private IUserSession&MockObject $userSession;

	private PermissionHandler&MockObject $permissionHandler;

	private IGroupManager&MockObject $groupManager;

	private IL10N&MockObject $l10n;

	private LoggerInterface&MockObject $logger;

	private LifecycleValidationListener $listener;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$logger = $this->createMock(LoggerInterface::class);
		$this->logger = $logger;
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->groupManager->method('getUserGroupIds')->willReturn([]);

		// The engine's fallback message is the only translated string here; an
		// author's own `message` must reach the refusal untouched, so a test
		// that saw t() called for one could not tell the two apart. Echoing the
		// key back keeps that distinction visible in assertions.
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('getLanguageCode')->willReturn('en');
		$this->l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		// LifecycleGuardRegistry is final and cannot be doubled; drive a real
		// instance through a mocked container that returns the test guard.
		$this->guardContainer = $this->createMock(ContainerInterface::class);
		$serverContainer = $this->createMock(IServerContainer::class);
		$serverContainer->method('get')->willThrowException(new \RuntimeException('not found'));
		$this->guardRegistry = new LifecycleGuardRegistry(new \OCA\OpenRegister\Service\Lifecycle\ContainerLookup($this->guardContainer, $serverContainer, $logger));

		$this->listener = new LifecycleValidationListener(
			new LifecycleTransitionAccess(new \OCA\OpenRegister\Listener\LifecycleEditReader(new \OCA\OpenRegister\Service\Lifecycle\SchemaReading($this->schemaMapper, $logger), new \OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver(new \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext())), $this->userSession, $this->permissionHandler),
			new LifecycleTransitionChecks($this->guardRegistry, new LifecycleConditionEvaluator(new LifecycleConditionReporting($this->l10n, $this->logger), new \OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCheck($this->realConditionDialect(), new \OCA\OpenRegister\Service\Lifecycle\LifecycleRuleCaller($this->userSession, $this->groupManager))), new \OCA\OpenRegister\Service\Rules\ConditionTracer(
				dialect: new \OCA\OpenRegister\Service\Rules\ConditionDialect(
					ast: new \OCA\OpenRegister\Service\Calculation\CalculationEvaluator(
						placeholders: new \OCA\OpenRegister\Search\Service\Search\PlaceholderResolver(
							userSession: $this->createMock(\OCP\IUserSession::class)
						)
					)
				)
			)),
			$this->createMock(\OCA\OpenRegister\Service\Rules\RuleRunRecorder::class)
		);
	}//end setUp()

	/**
	 * Register a guard instance to be resolved for the given tag.
	 *
	 * @param string $tag DI tag the transition `requires`.
	 * @param LifecycleGuardInterface $guard Guard instance to return.
	 *
	 * @return void
	 */
	private function registerGuard(string $tag, LifecycleGuardInterface $guard): void {
		$this->guardContainer->method('get')->with($tag)->willReturn($guard);
	}//end registerGuard()

	/**
	 * Build a schema whose configuration carries a lifecycle annotation.
	 *
	 * @param array<string, mixed>|null $lifecycle The x-openregister-lifecycle block, or null for no declaration.
	 *
	 * @return Schema
	 */
	private function schemaWithLifecycle(?array $lifecycle): Schema {
		$schema = new Schema();
		$schema->setSlug('voorstel');
		if ($lifecycle !== null) {
			$schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);
		} else {
			$schema->setConfiguration([]);
		}

		$this->schemaMapper->method('find')->willReturn($schema);
		return $schema;
	}//end schemaWithLifecycle()

	/**
	 * Build an ObjectUpdatingEvent moving the lifecycle field from
	 * $oldState to $newState.
	 *
	 * @param string $field Lifecycle field name.
	 * @param string $oldState Old state value.
	 * @param string $newState New state value.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function event(string $field, string $oldState, string $newState): ObjectUpdatingEvent {
		$old = new ObjectEntity();
		$old->setSchema('voorstel');
		$old->setObject([$field => $oldState]);

		$new = new ObjectEntity();
		$new->setSchema('voorstel');
		$new->setObject([$field => $newState]);

		return new ObjectUpdatingEvent(newObject: $new, oldObject: $old);
	}//end event()

	/**
	 * @return void
	 */
	private function loginAs(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end loginAs()

	private const VOORSTEL_LIFECYCLE = [
		'field' => 'lifecycle',
		'initial' => 'concept',
		'transitions' => [
			'indienen' => ['from' => 'concept', 'to' => 'in_parafering'],
			'completeren' => ['from' => 'in_parafering', 'to' => 'geparafeerd'],
		],
	];

	public function testAllowedTransitionPasses(): void {
		$this->schemaWithLifecycle(self::VOORSTEL_LIFECYCLE);
		$event = $this->event('lifecycle', 'concept', 'in_parafering');

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAllowedTransitionPasses()

	public function testIllegalTransitionIsRejected(): void {
		// concept -> geparafeerd is not a declared transition.
		$this->schemaWithLifecycle(self::VOORSTEL_LIFECYCLE);
		$event = $this->event('lifecycle', 'concept', 'geparafeerd');

		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('lifecycle-invalid-transition', $event->getErrors()['code']);
	}//end testIllegalTransitionIsRejected()

	/**
	 * A trusted write of declared state (an example-set refresh) may set the
	 * declared status without a transition, but only as the system: the same
	 * mark outside the system scope is judged like any other edit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-declared-state-as-the-system
	 */
	public function testADeclaredStateWriteAsTheSystemSkipsTheTransitionCheck(): void {
		$this->schemaWithLifecycle(self::VOORSTEL_LIFECYCLE);
		$actions  = new \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext();
		$listener = new LifecycleValidationListener(
			new LifecycleTransitionAccess(new \OCA\OpenRegister\Listener\LifecycleEditReader(new \OCA\OpenRegister\Service\Lifecycle\SchemaReading($this->schemaMapper, $this->logger), new \OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver($actions)), $this->userSession, $this->permissionHandler),
			new LifecycleTransitionChecks($this->guardRegistry, $this->createMock(LifecycleConditionEvaluator::class), new \OCA\OpenRegister\Service\Rules\ConditionTracer(dialect: $this->realConditionDialect())),
			$this->createMock(\OCA\OpenRegister\Service\Rules\RuleRunRecorder::class)
		);

		$outside = $this->event('lifecycle', 'geparafeerd', 'concept');
		$outside->getNewObject()->setUuid('voorstel-1');
		$actions->enterDeclaredState(uuid: 'voorstel-1');
		$listener->handle($outside);
		$this->assertTrue($outside->isPropagationStopped(), 'the mark alone is not enough');

		$inside = $this->event('lifecycle', 'geparafeerd', 'concept');
		$inside->getNewObject()->setUuid('voorstel-1');
		(new \OCA\OpenRegister\Service\SystemOperationContext())->run(static fn () => $listener->handle($inside));
		$this->assertFalse($inside->isPropagationStopped());

		$actions->leaveDeclaredState(uuid: 'voorstel-1');
		$after = $this->event('lifecycle', 'geparafeerd', 'concept');
		$after->getNewObject()->setUuid('voorstel-1');
		(new \OCA\OpenRegister\Service\SystemOperationContext())->run(static fn () => $listener->handle($after));
		$this->assertTrue($after->isPropagationStopped(), 'released, the system is judged like anybody');
	}//end testADeclaredStateWriteAsTheSystemSkipsTheTransitionCheck()

	/**
	 * A move off the transitions an app asked for is not judged against them, only while marked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testAnOffEdgeMoveSkipsTheTransitionCheckOnlyWhileMarked(): void {
		$this->schemaWithLifecycle(self::VOORSTEL_LIFECYCLE);
		$marks    = new \OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks();
		$listener = new LifecycleValidationListener(
			new LifecycleTransitionAccess(new \OCA\OpenRegister\Listener\LifecycleEditReader(new \OCA\OpenRegister\Service\Lifecycle\SchemaReading($this->schemaMapper, $this->logger), new \OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver(new \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext(), $marks)), $this->userSession, $this->permissionHandler),
			new LifecycleTransitionChecks($this->guardRegistry, $this->createMock(LifecycleConditionEvaluator::class), new \OCA\OpenRegister\Service\Rules\ConditionTracer(dialect: $this->realConditionDialect())),
			$this->createMock(\OCA\OpenRegister\Service\Rules\RuleRunRecorder::class)
		);

		$marks->enter(uuid: 'voorstel-1', app: 'dossiq');
		$inside = $this->event('lifecycle', 'concept', 'geparafeerd');
		$inside->getNewObject()->setUuid('voorstel-1');
		$listener->handle($inside);
		$this->assertFalse($inside->isPropagationStopped());

		$other = $this->event('lifecycle', 'concept', 'geparafeerd');
		$other->getNewObject()->setUuid('voorstel-2');
		$listener->handle($other);
		$this->assertTrue($other->isPropagationStopped(), 'the mark is per object');

		$empty = $this->event('lifecycle', 'concept', '');
		$empty->getNewObject()->setUuid('voorstel-1');
		$listener->handle($empty);
		$this->assertTrue($empty->isPropagationStopped(), 'an empty state is still refused');

		$marks->leave(uuid: 'voorstel-1');
		$after = $this->event('lifecycle', 'concept', 'geparafeerd');
		$after->getNewObject()->setUuid('voorstel-1');
		$listener->handle($after);
		$this->assertSame('lifecycle-invalid-transition', $after->getErrors()['code'], 'released, the move is judged again');
	}//end testAnOffEdgeMoveSkipsTheTransitionCheckOnlyWhileMarked()

	public function testGuardDeniedIsRejected(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['indienen']['requires'] = 'procest.voorstel.submitGuard';
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('alice');

		$guard = $this->createMock(LifecycleGuardInterface::class);
		$guard->method('check')->willReturn(GuardResult::deny('Required fields missing.'));
		$this->registerGuard('procest.voorstel.submitGuard', $guard);

		$event = $this->event('lifecycle', 'concept', 'in_parafering');
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('lifecycle-guard-denied', $event->getErrors()['code']);
	}//end testGuardDeniedIsRejected()

	public function testGuardAllowedPasses(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['indienen']['requires'] = 'procest.voorstel.submitGuard';
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('alice');

		$guard = $this->createMock(LifecycleGuardInterface::class);
		$guard->method('check')->willReturn(GuardResult::allow());
		$this->registerGuard('procest.voorstel.submitGuard', $guard);

		$event = $this->event('lifecycle', 'concept', 'in_parafering');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testGuardAllowedPasses()

	public function testUnauthorizedTransitionIsRejected(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['completeren']['authorization'] = ['vergunningverleners'];
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('bob');

		$this->permissionHandler->method('isTransitionAuthorized')->willReturn(false);

		$event = $this->event('lifecycle', 'in_parafering', 'geparafeerd');
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('lifecycle-transition-unauthorized', $event->getErrors()['code']);
	}//end testUnauthorizedTransitionIsRejected()

	public function testAuthorizedTransitionPasses(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['completeren']['authorization'] = ['vergunningverleners'];
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('carol');

		$this->permissionHandler->method('isTransitionAuthorized')->willReturn(true);

		$event = $this->event('lifecycle', 'in_parafering', 'geparafeerd');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAuthorizedTransitionPasses()

	public function testSchemaWithoutLifecycleIsUnaffected(): void {
		// No lifecycle declaration → listener must not touch the event,
		// even for a value change. PermissionHandler/guard must never be called.
		$this->schemaWithLifecycle(null);
		$this->permissionHandler->expects($this->never())->method('isTransitionAuthorized');
		$this->guardContainer->expects($this->never())->method('get');

		$event = $this->event('status', 'anything', 'whatever');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testSchemaWithoutLifecycleIsUnaffected()

	public function testPropertyAliasDrivesEnforcement(): void {
		// Annotation authored with `property` instead of `field` must still enforce.
		$lifecycle = [
			'property' => 'lifecycle',
			'initial' => 'concept',
			'transitions' => ['indienen' => ['from' => 'concept', 'to' => 'in_parafering']],
		];
		$this->schemaWithLifecycle($lifecycle);

		$event = $this->event('lifecycle', 'concept', 'geparafeerd');
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('lifecycle-invalid-transition', $event->getErrors()['code']);
	}//end testPropertyAliasDrivesEnforcement()
	public function testAGuardThatAsksForTheStoredObjectReceivesIt(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['indienen']['requires'] = 'app.request.noSelfApproval';
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('alice');

		$guard = new class implements LifecycleTransitionGuardInterface {
			public ?LifecycleGuardContext $seen = null;

			public function check(array $object, string $action, string $userId): GuardResult {
				return GuardResult::deny('the payload-only check must not run');
			}

			public function checkTransition(LifecycleGuardContext $context): GuardResult {
				$this->seen = $context;
				return GuardResult::allow();
			}
		};
		$this->registerGuard('app.request.noSelfApproval', $guard);

		$event = $this->event('lifecycle', 'concept', 'in_parafering');
		$event->getOldObject()->setObject(['lifecycle' => 'concept', 'requestedBy' => 'alice']);
		$event->getNewObject()->setObject(['lifecycle' => 'in_parafering', 'requestedBy' => 'bob']);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('alice', $guard->seen?->storedData()['requestedBy']);
		$this->assertSame('bob', $guard->seen?->object['requestedBy']);
		$this->assertSame('indienen', $guard->seen?->action);
		$this->assertSame('alice', $guard->seen?->userId);
	}//end testAGuardThatAsksForTheStoredObjectReceivesIt()

	public function testAStoredObjectGuardCannotBeFooledByThePayload(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['indienen']['requires'] = 'app.request.noSelfApproval';
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('alice');

		$guard = new class implements LifecycleTransitionGuardInterface {
			public function check(array $object, string $action, string $userId): GuardResult {
				return GuardResult::allow();
			}

			public function checkTransition(LifecycleGuardContext $context): GuardResult {
				if (($context->storedData()['requestedBy'] ?? null) === $context->userId) {
					return GuardResult::deny('You cannot approve your own request.');
				}

				return GuardResult::allow();
			}
		};
		$this->registerGuard('app.request.noSelfApproval', $guard);

		$event = $this->event('lifecycle', 'concept', 'in_parafering');
		$event->getOldObject()->setObject(['lifecycle' => 'concept', 'requestedBy' => 'alice']);
		$event->getNewObject()->setObject(['lifecycle' => 'in_parafering', 'requestedBy' => 'bob']);
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('You cannot approve your own request.', $event->getErrors()['message']);
	}//end testAStoredObjectGuardCannotBeFooledByThePayload()

	public function testAPayloadIdNamingAnotherObjectDoesNotMoveTheGuard(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['indienen']['requires'] = 'app.request.noSelfApproval';
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('alice');

		$guard = new class implements LifecycleTransitionGuardInterface {
			public ?LifecycleGuardContext $seen = null;

			public function check(array $object, string $action, string $userId): GuardResult {
				return GuardResult::allow();
			}

			public function checkTransition(LifecycleGuardContext $context): GuardResult {
				$this->seen = $context;
				return GuardResult::allow();
			}
		};
		$this->registerGuard('app.request.noSelfApproval', $guard);

		$event = $this->event('lifecycle', 'concept', 'in_parafering');
		$event->getOldObject()->setUuid('real-request');
		$event->getOldObject()->setObject(['lifecycle' => 'concept', 'requestedBy' => 'alice']);
		$event->getNewObject()->setUuid('real-request');
		$event->getNewObject()->setObject(['lifecycle' => 'in_parafering', 'id' => 'someone-elses-request']);
		$this->listener->handle($event);

		$this->assertSame('someone-elses-request', $guard->seen?->object['id']);
		$this->assertSame('real-request', $guard->seen?->uuid());
		$this->assertSame('real-request', $guard->seen?->stored->getUuid());
		$this->assertSame('alice', $guard->seen?->storedData()['requestedBy']);
	}//end testAPayloadIdNamingAnotherObjectDoesNotMoveTheGuard()

	public function testAPayloadGuardStillReceivesThePayload(): void {
		$lifecycle = self::VOORSTEL_LIFECYCLE;
		$lifecycle['transitions']['indienen']['requires'] = 'procest.voorstel.submitGuard';
		$this->schemaWithLifecycle($lifecycle);
		$this->loginAs('alice');

		$seen = [];
		$guard = $this->createMock(LifecycleGuardInterface::class);
		$guard->method('check')->willReturnCallback(
			static function (array $object, string $action, string $userId) use (&$seen): GuardResult {
				$seen = [$object['lifecycle'] ?? null, $action, $userId];
				return GuardResult::allow();
			}
		);
		$this->registerGuard('procest.voorstel.submitGuard', $guard);

		$event = $this->event('lifecycle', 'concept', 'in_parafering');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame(['in_parafering', 'indienen', 'alice'], $seen);
	}//end testAPayloadGuardStillReceivesThePayload()

	/**
	 * #4074: a self-transition the engine names (succeeded -> succeeded) runs its
	 * guard; a plain save that leaves the state alone is not judged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testANamedSelfTransitionRunsItsGuardAndAPlainSaveDoesNot(): void {
		$this->schemaWithLifecycle([
			'field' => 'lifecycle',
			'initial' => 'running',
			'transitions' => [
				'succeed' => ['from' => 'running', 'to' => 'succeeded'],
				'recordFeedback' => ['from' => ['succeeded'], 'to' => 'succeeded', 'requires' => 'learniq.feedbackGuard', 'authorization' => ['coordinators']],
			],
		]);
		$this->loginAs('alice');
		$context  = new \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext();
		$listener = new LifecycleValidationListener(
			new LifecycleTransitionAccess(new \OCA\OpenRegister\Listener\LifecycleEditReader(new \OCA\OpenRegister\Service\Lifecycle\SchemaReading($this->schemaMapper, $this->logger), new \OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver($context)), $this->userSession, $this->permissionHandler),
			new LifecycleTransitionChecks($this->guardRegistry, $this->createMock(LifecycleConditionEvaluator::class), new \OCA\OpenRegister\Service\Rules\ConditionTracer(dialect: $this->realConditionDialect())),
			$this->createMock(\OCA\OpenRegister\Service\Rules\RuleRunRecorder::class)
		);

		$this->permissionHandler->method('isTransitionAuthorized')->willReturn(true);
		$guard = $this->createMock(LifecycleGuardInterface::class);
		$guard->expects($this->once())->method('check')->willReturn(GuardResult::deny('Only the coordinator records feedback.'));
		$this->registerGuard('learniq.feedbackGuard', $guard);

		$plain = $this->event('lifecycle', 'succeeded', 'succeeded');
		$plain->getNewObject()->setUuid('job-1');
		$listener->handle($plain);
		$this->assertFalse($plain->isPropagationStopped(), 'a plain save names no transition');

		$context->declare(uuid: 'job-1', action: 'recordFeedback');
		$named = $this->event('lifecycle', 'succeeded', 'succeeded');
		$named->getNewObject()->setUuid('job-1');
		$listener->handle($named);
		$this->assertTrue($named->isPropagationStopped(), 'the self-transition is judged');
		$this->assertSame('lifecycle-guard-denied', $named->getErrors()['code']);
	}//end testANamedSelfTransitionRunsItsGuardAndAPlainSaveDoesNot()
}//end class
