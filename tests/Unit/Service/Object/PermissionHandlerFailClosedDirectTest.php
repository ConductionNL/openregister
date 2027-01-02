<?php

/**
 * PermissionHandler's failure branches: each one fails in the direction that lets nobody in by accident.
 *
 * A collaborator that cannot be reached (the break-glass service, the party role slots, the
 * derived grant store, the app config, the event dispatcher) never widens access: an emergency
 * grant that cannot be read admits nobody, a derivation that cannot be read derives nothing, an
 * unreadable inheritFromPublic cascade takes the tenant default, and a failed audit dispatch is
 * only a warning. The getAuthorizedGroups reader is pinned beside them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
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

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionCheck;
use OCA\OpenRegister\Service\Object\Permission\PermissionEvents;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use OCA\OpenRegister\Service\Rbac\BreakGlassService;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStore;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ProvenanceRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\CustomScopeEvaluatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantUse::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenNarrowing::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantSource::class)]
final class PermissionHandlerFailClosedDirectTest extends TestCase {

	/**
	 * The app config double.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * The container double.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A handler over the doubles.
	 *
	 * @param IEventDispatcher|null $events The event dispatcher.
	 * @param DerivedGrantStore|null $derived The derived grant store.
	 *
	 * @return PermissionHandler The handler.
	 */
	private function handler(?IEventDispatcher $events = null, ?DerivedGrantStore $derived = null): PermissionHandler {
		return PermissionHandlerFactory::create(
			userSession: $this->createMock(IUserSession::class),
			userManager: $this->createMock(IUserManager::class),
			groupManager: $this->createMock(IGroupManager::class),
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			objectEntityMapper: $this->createMock(MagicMapperInterface::class),
			conditionMatcher: $this->createMock(ConditionMatcher::class),
			appConfig: $this->appConfig,
			logger: $this->logger,
			container: $this->container,
			eventDispatcher: $events,
			derivedGrantStore: $derived,
		);
	}//end handler()

	/**
	 * Call a private method of the handler.
	 *
	 * @param PermissionHandler $handler The handler.
	 * @param string $method The method.
	 * @param mixed ...$args Its arguments, by name.
	 *
	 * @return mixed What it returns.
	 */
	private function call(PermissionHandler $handler, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(PermissionHandler::class, $method))->invoke($handler, ...$args);
	}//end call()

	/**
	 * A schema with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $id = 4): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('cases');

		return $schema;
	}//end schema()

	/**
	 * A schema (id 11) whose authorization block cannot be read, counting the reads.
	 *
	 * @return Schema The schema; its public `reads` counts the attempts.
	 */
	private function unreadableSchema(): Schema {
		$schema = new class extends Schema {
			/**
			 * How often the authorization was read.
			 *
			 * @var int
			 */
			public int $reads = 0;

			/**
			 * An authorization block that cannot be read.
			 *
			 * @return array|null Never returns.
			 */
			public function getAuthorization(): ?array {
				$this->reads++;
				throw new RuntimeException('bad json');
			}//end getAuthorization()
		};
		$schema->setId(11);

		return $schema;
	}//end unreadableSchema()

	// -------------------------------------------------------------- readers

	/**
	 * No authorization or no rule for the action means every group; a rule gives its groups.
	 *
	 * @return void
	 */
	public function testGetAuthorizedGroups(): void {
		$handler = $this->handler();

		$this->assertSame([], $handler->getAuthorizedGroups(null, 'read'));
		$this->assertSame([], $handler->getAuthorizedGroups([], 'read'));
		$this->assertSame([], $handler->getAuthorizedGroups(['update' => ['editors']], 'read'));
		$this->assertSame(['readers', 'editors'], $handler->getAuthorizedGroups(['read' => ['readers', 'editors']], 'read'));
	}//end testGetAuthorizedGroups()

	// ------------------------------------------------- unreachable services

	/**
	 * A break-glass service the container cannot give admits nobody.
	 *
	 * @return void
	 */
	public function testAnUnreachableBreakGlassServiceIsNone(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('not registered'));

		$this->assertNull($this->call($this->handler(), 'breakGlass'));
	}//end testAnUnreachableBreakGlassServiceIsNone()

	/**
	 * Something else under the break-glass id is not taken for it.
	 *
	 * @return void
	 */
	public function testAForeignBreakGlassEntryIsNone(): void {
		$this->container->method('get')->willReturn(new \stdClass());

		$this->assertNull($this->call($this->handler(), 'breakGlass'));
	}//end testAForeignBreakGlassEntryIsNone()

	/**
	 * The container's break-glass service is used when none is injected.
	 *
	 * @return void
	 */
	public function testTheContainersBreakGlassServiceIsUsed(): void {
		$service = $this->createMock(BreakGlassService::class);
		$this->container->method('get')->with(BreakGlassService::class)->willReturn($service);

		$this->assertSame($service, $this->call($this->handler(), 'breakGlass'));
	}//end testTheContainersBreakGlassServiceIsUsed()

	/**
	 * Party role slots: the container's resolver answers, anything else or a failure holds no role.
	 *
	 * @return void
	 */
	public function testPartyRoleSlotsFromTheContainer(): void {
		$resolver = $this->createMock(PartyRoleSlotResolver::class);
		$resolver->expects($this->once())->method('rolesHeldBy')->with('alice', 'obj-1')->willReturn(['zaakbehandelaar']);
		$answers = [$resolver, new \stdClass(), new RuntimeException('not registered')];
		$this->container->method('get')->with(PartyRoleSlotResolver::class)->willReturnCallback(
			static function () use (&$answers): mixed {
				$answer = array_shift($answers);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);
		$handler = $this->handler();

		$this->assertSame(['zaakbehandelaar'], $this->call($handler, 'partyRolesHeldBy', 'alice', 'obj-1'));
		$this->assertSame([], $this->call($handler, 'partyRolesHeldBy', 'alice', 'obj-1'));
		$this->assertSame([], $this->call($handler, 'partyRolesHeldBy', 'alice', 'obj-1'));
	}//end testPartyRoleSlotsFromTheContainer()

	/**
	 * Derived grants that cannot be read derive no group, and the failure is logged.
	 *
	 * @return void
	 */
	public function testUnreadableDerivedGrantsDeriveNothing(): void {
		$store = $this->createMock(DerivedGrantStore::class);
		$store->method('grantsFor')->willThrowException(new RuntimeException('store down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not read the derived grants'),
			$this->callback(static fn (array $context): bool => $context['userId'] === 'anja' && $context['error'] === 'store down')
		);

		$this->assertSame([], $this->call($this->handler(derived: $store), 'derivedGroupsFor', userId: 'anja', schema: $this->schema()));
	}//end testUnreadableDerivedGrantsDeriveNothing()

	// ------------------------------------------------------------ app config

	/**
	 * An unreachable app config keeps default-closed off.
	 *
	 * @return void
	 */
	public function testDefaultClosedIsOffWhenTheConfigCannotBeRead(): void {
		$this->appConfig->method('getValueBool')->willThrowException(new RuntimeException('db down'));

		$this->assertFalse($this->call($this->handler(), 'isDefaultClosedEnforced'));
	}//end testDefaultClosedIsOffWhenTheConfigCannotBeRead()

	/**
	 * Default-closed follows the setting when it can be read.
	 *
	 * @return void
	 */
	public function testDefaultClosedFollowsTheSetting(): void {
		$this->appConfig->method('getValueBool')->willReturn(true);

		$this->assertTrue($this->call($this->handler(), 'isDefaultClosedEnforced'));
	}//end testDefaultClosedFollowsTheSetting()

	/**
	 * A cascade that fails takes the tenant default, logs it, and remembers it for the schema.
	 *
	 * @return void
	 */
	public function testAFailingInheritFromPublicCascadeTakesTheTenantDefault(): void {
		$schema = $this->unreadableSchema();
		$this->appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => ($key === 'rbac.inherit_from_public_default') ? false : $default
		);
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('inheritFromPublic resolution failed'),
			$this->callback(static fn (array $context): bool => $context['schemaId'] === 11 && $context['default'] === false && $context['error'] === 'bad json')
		);
		$handler = $this->handler();

		$this->assertFalse($handler->resolveInheritFromPublic($schema));
		// Remembered: the schema is not read a second time.
		$this->assertFalse($handler->resolveInheritFromPublic($schema));
		$this->assertSame(1, $schema->reads);
	}//end testAFailingInheritFromPublicCascadeTakesTheTenantDefault()

	// ---------------------------------------------------------------- events

	/**
	 * A failing custom-scope audit event is a warning, never a failed check.
	 *
	 * @return void
	 */
	public function testAFailingCustomScopeEventIsOnlyAWarning(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->expects($this->once())->method('dispatchTyped')->willThrowException(new \Exception('listener broke'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[PermissionHandler] CustomScopeEvaluatedEvent dispatch failed',
			$this->callback(static fn (array $context): bool => $context['action'] === 'read' && $context['error'] === 'listener broke')
		);

		// The dispatch moved to PermissionEvents (#23744); the handler still builds it and owns the log line.
		$dispatch = $this->call($this->handler(events: $events), 'events');
		(new ReflectionMethod(PermissionEvents::class, 'customScopeEvaluated'))->invoke($dispatch, check: new PermissionCheck(schema: $this->schema(), action: 'read'), verdict: true);
	}//end testAFailingCustomScopeEventIsOnlyAWarning()
	// ------------------------------------------------------- unresolvable

	/**
	 * A cascade that cannot be read is reported as unresolvable for every action, not as an absence.
	 *
	 * @return void
	 */
	public function testProvenanceOfAnUnreadableCascadeIsUnresolvable(): void {
		$report = $this->handler()->provenanceFor(
			new ProvenanceRequest(schema: $this->unreadableSchema(), actions: ['read', 'update'], userId: 'anja', object: null)
		);

		$this->assertSame(
			['read' => ['source' => 'unresolvable', 'granted' => false], 'update' => ['source' => 'unresolvable', 'granted' => false]],
			$report
		);
	}//end testProvenanceOfAnUnreadableCascadeIsUnresolvable()

	/**
	 * A remote recipient whose rules cannot be read is denied as unresolvable, naming the first principal.
	 *
	 * @return void
	 */
	public function testARemoteRecipientOfAnUnreadableCascadeIsDenied(): void {
		$denial = $this->handler()->remoteRecipientDenial($this->unreadableSchema(), new ObjectEntity(), ['federated:bob', 'group:x'], 'read');

		$this->assertSame(
			['rule' => null, 'principal' => 'federated:bob', 'action' => 'read', 'conditional' => false, 'unresolvable' => true],
			$denial
		);
	}//end testARemoteRecipientOfAnUnreadableCascadeIsDenied()

	// ------------------------------------------------------- token ceiling on per-object grants

	/**
	 * A handler with a token narrower wired in, over the doubles.
	 *
	 * @return PermissionHandler The handler.
	 */
	private function tokenHandler(): PermissionHandler {
		return PermissionHandlerFactory::create(
			userSession: $this->createMock(IUserSession::class),
			userManager: $this->createMock(IUserManager::class),
			groupManager: $this->createMock(IGroupManager::class),
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			objectEntityMapper: $this->createMock(MagicMapperInterface::class),
			conditionMatcher: $this->createMock(ConditionMatcher::class),
			appConfig: $this->appConfig,
			logger: $this->logger,
			container: $this->container,
			tokenGrantSource: new \OCA\OpenRegister\Service\Rbac\TokenGrantSource(),
			tokenGrantNarrower: new \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower(),
		);
	}//end tokenHandler()

	/**
	 * An update check under a block narrowed to a read-only token, on an object whose own block grants a slot.
	 *
	 * @param Schema|null $schema The schema, a plain one when null.
	 *
	 * @return PermissionCheck The check.
	 */
	private function updateUnderReadOnlyToken(?Schema $schema = null): PermissionCheck {
		$slot = [['partyRole' => 'behandelaar']];
		$block = (new \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower())->narrow(
			authorization: ['read' => ['medewerkers']],
			use: new \OCA\OpenRegister\Service\Rbac\TokenGrantUse(
				grant: new \OCA\OpenRegister\Service\Rbac\TokenGrant(
					verbs: ['read'],
					reach: new \OCA\OpenRegister\Service\Rbac\TokenGrantReach(schemas: ['cases']),
					terms: new \OCA\OpenRegister\Service\Rbac\TokenGrantTerms(expiresAt: new \DateTimeImmutable('+10 years')),
					tokenId: 'leverancier'
				),
				target: new \OCA\OpenRegister\Service\Rbac\TokenGrantTarget(schemaSlug: 'cases', registerSlug: 'zaken')
			)
		);
		$block['update'] = $slot;

		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setAuthorization(['update' => $slot]);

		$check = new PermissionCheck(schema: ($schema ?? $this->schema()), action: 'update');
		$check->userId = 'leverancier';
		$check->object = $object;
		$check->authorization = $block;

		return $check;
	}//end updateUnderReadOnlyToken()

	/**
	 * A read-only token holder who occupies a slot granting update is still refused the update.
	 *
	 * @return void
	 */
	public function testATokenCeilingRefusesASlotGrant(): void {
		$slots = $this->createMock(PartyRoleSlotResolver::class);
		$slots->expects($this->never())->method('rolesHeldBy');
		$this->container->method('get')->willReturn($slots);

		$this->assertFalse($this->call($this->tokenHandler(), 'slotGrants', check: $this->updateUnderReadOnlyToken()));
	}//end testATokenCeilingRefusesASlotGrant()

	/**
	 * A read-only token holder with an emergency take for update is still refused the update.
	 *
	 * @return void
	 */
	public function testATokenCeilingRefusesABreakGlassGrant(): void {
		$schema = $this->schema();
		$schema->setConfiguration([Schema::BREAK_GLASS_ANNOTATION => ['verbs' => ['update'], 'maxDuration' => 'PT1H', 'notify' => ['users' => ['admin']]]]);
		$service = $this->createMock(BreakGlassService::class);
		$service->expects($this->never())->method('grants');
		$this->container->method('get')->willReturn($service);

		$this->assertFalse($this->call($this->tokenHandler(), 'breakGlassGrants', check: $this->updateUnderReadOnlyToken(schema: $schema)));
	}//end testATokenCeilingRefusesABreakGlassGrant()

	/**
	 * A read-only token holder with a current relationship granting update is still refused the update.
	 *
	 * @return void
	 */
	public function testATokenCeilingRefusesARelationshipGrant(): void {
		$resolver = $this->createMock(\OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver::class);
		$resolver->expects($this->never())->method('grantFor');
		$this->container->method('get')->willReturn($resolver);

		$this->assertFalse($this->call($this->tokenHandler(), 'relationshipGrants', check: $this->updateUnderReadOnlyToken()));
	}//end testATokenCeilingRefusesARelationshipGrant()

	/**
	 * The container's relationship grant resolver is used when none is injected.
	 *
	 * @return void
	 */
	public function testTheContainersRelationshipResolverIsUsed(): void {
		$resolver = $this->createMock(\OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver::class);
		$this->container->method('get')->with(\OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver::class)->willReturn($resolver);

		$this->assertSame($resolver, $this->call($this->handler(), 'relationshipGrantResolver'));
	}//end testTheContainersRelationshipResolverIsUsed()

	/**
	 * Without an object nobody holds a slot, and no resolver is asked.
	 *
	 * @return void
	 */
	public function testNoObjectHoldsNoSlot(): void {
		$this->container->expects($this->never())->method('get');

		$this->assertSame([], $this->call($this->handler(), 'slotsHeldBy', 'alice', null));
	}//end testNoObjectHoldsNoSlot()

	/**
	 * An authorization block that cannot be encoded gets no baseline cache key.
	 *
	 * @return void
	 */
	public function testAnUnencodableAuthorizationHasNoBaselineKey(): void {
		$schema = $this->schema();
		$schema->setAuthorization(['read' => [NAN]]);

		$this->assertNull($this->call($this->handler(), 'baselineCacheKey', schema: $schema));

		$schema->setAuthorization(['read' => ['medewerkers']]);
		$this->assertSame('4|' . md5((string)json_encode(['read' => ['medewerkers']])), $this->call($this->handler(), 'baselineCacheKey', schema: $schema));
	}//end testAnUnencodableAuthorizationHasNoBaselineKey()
}//end class
