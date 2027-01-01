<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\RbacPermissionAsk;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;

/**
 * Unit tests for MagicRbacHandler::hasPermission().
 *
 * Verifies that the PHP-side permission-check path:
 *   - short-circuits on admin / owner bypass (no ConditionMatcher call)
 *   - grants access for simple `public` / group-match rules without delegation
 *   - delegates conditional rule evaluation (rules with a `match` clause) to
 *     {@see ConditionMatcher}, matching the behaviour of PermissionHandler
 *     (ADR-011 — single PHP-side evaluator).
 *
 * These tests are the parity counterpart to PermissionHandlerRbacTest's
 * ConditionMatcher-delegation tests: the same rule grammar must produce the
 * same verdict in both handlers because both pipe through the same service.
 *
 * The SQL-emission path (applyRbacFilters / buildRbacConditionsSql) is
 * covered by the integration test at tests/Db/MagicRbacHandlerIntegrationTest.php.
 */
class MagicRbacHandlerTest extends TestCase {
	private MagicRbacHandler $handler;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private IUserManager&MockObject $userManager;
	private IAppConfig&MockObject $appConfig;
	private ConditionMatcher&MockObject $conditionMatcher;
	private ContainerInterface&MockObject $container;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->conditionMatcher = $this->createMock(ConditionMatcher::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->handler = new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $this->userSession,
				groupManager: $this->groupManager,
				userManager: $this->userManager
			),
			settings: new MagicRbacSettings(
				appConfig: $this->appConfig
			),
			support: new MagicRbacSupport(
				conditionMatcher: $this->conditionMatcher,
				container: $this->container,
				logger: $this->logger
			)
		);
	}

	private function mockUser(?string $uid, array $groups): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn($groups);
		// Nextcloud's own administrator check, as it answers inside allowed_admin_ranges.
		$this->groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
	}

	private function createSchema(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setAuthorization($authorization);
		$schema->setTitle('Test Schema');
		return $schema;
	}

	/**
	 * An administrator passes a conditional (match) rule without the condition being evaluated.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-admin-bypasses-vertrouwelijkheidaanduiding-filtering
	 */
	public function testAdminBypassShortCircuitsBeforeConditionMatcher(): void {
		$this->mockUser('admin1', ['admin']);
		$schema = $this->createSchema([
			'read' => [['group' => 'behandelaars', 'match' => ['status' => 'open']]],
		]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertTrue($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	public function testOwnerBypassShortCircuitsBeforeConditionMatcher(): void {
		$this->mockUser('jan', ['medewerkers']);
		$schema = $this->createSchema([
			'read' => [['group' => 'behandelaars', 'match' => ['status' => 'open']]],
		]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertTrue(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: 'jan',
					objectData: ['status' => 'closed']
				)
			)
		);
	}

	public function testNoAuthorizationGrantsOpenAccess(): void {
		$this->mockUser('jan', ['medewerkers']);
		$schema = $this->createSchema(null);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertTrue($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/rbac-default-deny/spec.md#requirement-a-non-empty-authorization-block-shall-fail-closed-per-action
	 * @spec openspec/specs/rbac-default-deny/spec.md#requirement-the-fail-closed-default-shall-be-enforced-consistently-across-all-rbac-paths
	 */
	public function testActionNotConfiguredOnNonEmptyBlockDeniesAccess(): void {
		// Fail-closed (rbac-default-deny): once a schema opts into authorization
		// (non-empty block), an action that is not listed is denied for a
		// non-admin / non-owner — even though another action (read) is granted.
		$this->mockUser('jan', ['medewerkers']);
		$schema = $this->createSchema([
			'read' => ['behandelaars'],
			// 'update' deliberately omitted → must now DENY.
		]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertFalse($this->handler->hasPermission(new RbacPermissionAsk($schema, 'update')));
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/rbac-default-deny/spec.md#requirement-a-non-empty-authorization-block-shall-fail-closed-per-action
	 */
	public function testActionNotConfiguredOnNonEmptyBlockDeniesAnonymous(): void {
		// The fail-closed default applies to the `public`/anonymous pseudo-group
		// too: a non-empty block that omits the action denies anonymous callers.
		$this->mockUser(null, []);
		$schema = $this->createSchema([
			'read' => ['public'],
			// 'delete' deliberately omitted → anonymous must be denied.
		]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertFalse($this->handler->hasPermission(new RbacPermissionAsk($schema, 'delete')));
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/rbac-default-deny/spec.md#requirement-the-fail-closed-default-shall-be-enforced-consistently-across-all-rbac-paths
	 */
	public function testSimplePublicRuleGrantsAnonymousAccessWithoutDelegation(): void {
		$this->mockUser(null, []);
		$schema = $this->createSchema(['read' => ['public']]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertTrue($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	public function testSimpleGroupRuleGrantsMemberWithoutDelegation(): void {
		$this->mockUser('jan', ['behandelaars']);
		$schema = $this->createSchema(['read' => ['behandelaars']]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertTrue($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	public function testSimpleGroupRuleDeniesNonMemberWithoutDelegation(): void {
		$this->mockUser('jan', ['kcc-team']);
		$schema = $this->createSchema(['read' => ['behandelaars']]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertFalse($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	public function testConditionalPublicRuleWithMatchDelegatesToConditionMatcher(): void {
		$this->mockUser(null, []);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'public', 'match' => ['publishDate' => ['$lte' => '$now']]],
			],
		]);

		$this->conditionMatcher
			->expects($this->once())
			->method('objectMatchesConditions')
			->with(
				['publishDate' => '2025-01-01'],
				['publishDate' => ['$lte' => '$now']]
			)
			->willReturn(true);

		$this->assertTrue(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: null,
					objectData: ['publishDate' => '2025-01-01']
				)
			)
		);
	}

	public function testConditionalRuleReturnsFalseWhenConditionMatcherReturnsFalse(): void {
		$this->mockUser(null, []);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'public', 'match' => ['publishDate' => ['$lte' => '$now']]],
			],
		]);

		$this->conditionMatcher
			->expects($this->once())
			->method('objectMatchesConditions')
			->willReturn(false);

		$this->assertFalse(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: null,
					objectData: ['publishDate' => '2099-01-01']
				)
			)
		);
	}

	public function testConditionalRuleSkippedWhenUserDoesNotQualifyForGroup(): void {
		$this->mockUser('jan', ['kcc-team']);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'behandelaars', 'match' => ['status' => 'open']],
			],
		]);

		// User is not in 'behandelaars' → rule is skipped, no delegation, no access.
		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertFalse(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: null,
					objectData: ['status' => 'open']
				)
			)
		);
	}

	public function testConditionalRuleDoesNotGrantWhenNoObjectDataSupplied(): void {
		// #1954: without object data the match cannot be evaluated, so the rule
		// does not grant; a predicate that cannot be tested must not widen to the schema.
		$this->mockUser('jan', ['behandelaars']);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'behandelaars', 'match' => ['status' => 'open']],
			],
		]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertFalse($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	public function testUnconditionalRuleStillGrantsWhenNoObjectDataSupplied(): void {
		// The other rules of the caller still decide: a plain group entry grants without object data.
		$this->mockUser('jan', ['behandelaars']);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'behandelaars', 'match' => ['status' => 'open']],
				['group' => 'behandelaars'],
			],
		]);

		$this->assertTrue($this->handler->hasPermission(new RbacPermissionAsk($schema, 'read')));
	}

	public function testConditionalRuleWithEmptyMatchActsAsPlainGroupMatch(): void {
		$this->mockUser('jan', ['behandelaars']);
		$schema = $this->createSchema([
			'read' => [['group' => 'behandelaars', 'match' => []]],
		]);

		$this->conditionMatcher
			->expects($this->never())
			->method('objectMatchesConditions');

		$this->assertTrue(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: null,
					objectData: ['status' => 'anything']
				)
			)
		);
	}

	public function testInOperatorDelegation(): void {
		$this->mockUser('jan', ['behandelaars']);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'behandelaars', 'match' => ['status' => ['$in' => ['open', 'review']]]],
			],
		]);

		$this->conditionMatcher
			->expects($this->once())
			->method('objectMatchesConditions')
			->with(
				$this->anything(),
				['status' => ['$in' => ['open', 'review']]]
			)
			->willReturn(true);

		$this->assertTrue(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: null,
					objectData: ['status' => 'open']
				)
			)
		);
	}

	public function testUserIdVariableDelegation(): void {
		$this->mockUser('jan', ['medewerkers']);
		$schema = $this->createSchema([
			'read' => [
				['group' => 'medewerkers', 'match' => ['assignedTo' => '$userId']],
			],
		]);

		$this->conditionMatcher
			->expects($this->once())
			->method('objectMatchesConditions')
			->willReturn(true);

		$this->assertTrue(
			$this->handler->hasPermission(
				ask: new RbacPermissionAsk(
					schema: $schema,
					action: 'read',
					objectOwner: null,
					objectData: ['assignedTo' => 'jan']
				)
			)
		);
	}
}
