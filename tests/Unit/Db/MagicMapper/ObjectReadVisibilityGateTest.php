<?php

/**
 * The object read gate: one SQL filter on the read action, decided by the schema's authorization block.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/fix-object-read-visibility-gate/specs/rbac-scopes/spec.md#requirement-the-object-read-gate-is-one-sql-filter-on-the-read-action
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
final class ObjectReadVisibilityGateTest extends TestCase {

	private function handler(?string $userId): MagicRbacHandler {
		$userSession = $this->createMock(IUserSession::class);
		if ($userId === null) {
			$userSession->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$userSession->method('getUser')->willReturn($user);
		}

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['medewerkers']);
		$groupManager->method('isAdmin')->willReturn(false);

		$permissionHandler = $this->createMock(PermissionHandlerInterface::class);
		$permissionHandler->method('resolveAuthorization')->willReturnCallback(
			static fn (Schema $schema): ?array => PermissionHandler::stripMcpScope(authorization: $schema->getAuthorization())
		);
		$permissionHandler->method('resolveInheritFromPublic')->willReturn(false);

		$grants = $this->createMock(ObjectGrantResolver::class);
		$grants->method('isGranted')->willReturn(false);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[ObjectGrantResolver::class, $grants],
				[PermissionHandlerInterface::class, $permissionHandler],
				[PermissionHandler::class, $permissionHandler],
			]
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$appConfig->method('getValueBool')->willReturn(false);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $userSession,
				groupManager: $groupManager,
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(appConfig: $appConfig),
			support: new MagicRbacSupport(
				conditionMatcher: $this->createMock(ConditionMatcher::class),
				container: $container,
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end handler()

	private static function readConditions(MagicRbacHandler $handler, array $authorization): array {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Application');
		$schema->setAuthorization($authorization);

		return $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read'));
	}//end readConditions()

	public function testAnAuthenticatedReadRuleAdmitsASignedInCallerToEveryRow(): void {
		$result = self::readConditions($this->handler('jan'), ['read' => ['authenticated'], 'create' => ['admin']]);

		$this->assertFalse($result['bypass']);
		$this->assertNotSame([], $result['conditions'], 'an empty condition list denies every row');
		$this->assertFalse($this->ownRowsOnly($result), 'a signed-in caller is not narrowed to their own rows');
	}//end testAnAuthenticatedReadRuleAdmitsASignedInCallerToEveryRow()

	public function testAnAuthenticatedReadRuleAdmitsNoAnonymousRow(): void {
		$result = self::readConditions($this->handler(null), ['read' => ['authenticated'], 'create' => ['admin']]);

		$this->assertFalse($result['bypass']);
		$this->assertNotContains('1=1', $result['conditions']);
	}//end testAnAuthenticatedReadRuleAdmitsNoAnonymousRow()

	public function testANonEmptyBlockWithoutReadLeavesASignedInCallerOnlyTheirOwnRows(): void {
		$result = self::readConditions($this->handler('jan'), ['create' => ['admin'], 'update' => ['admin'], 'delete' => ['admin']]);

		$this->assertFalse($result['bypass']);
		$this->assertTrue($this->ownRowsOnly($result), 'only the owner condition remains');
	}//end testANonEmptyBlockWithoutReadLeavesASignedInCallerOnlyTheirOwnRows()

	public function testANonEmptyBlockWithoutReadAdmitsNoAnonymousRow(): void {
		$result = self::readConditions($this->handler(null), ['create' => ['admin'], 'update' => ['admin'], 'delete' => ['admin']]);

		$this->assertFalse($result['bypass']);
		$this->assertNotContains('1=1', $result['conditions']);
	}//end testANonEmptyBlockWithoutReadAdmitsNoAnonymousRow()

	public function testAnEmptyBlockAddsNoReadRule(): void {
		$open          = self::readConditions($this->handler('jan'), []);
		$authenticated = self::readConditions($this->handler('jan'), ['read' => ['authenticated'], 'create' => ['admin']]);

		$this->assertFalse($open['bypass'], 'a row that is itself private still narrows the list');
		$this->assertSame($authenticated, $open, 'an empty block filters like a read rule that admits the caller');
		$this->assertFalse($this->ownRowsOnly($open));
	}//end testAnEmptyBlockAddsNoReadRule()

	public function testThereIsNoPostLoadReadFilter(): void {
		$this->assertFalse(method_exists(PermissionHandler::class, 'filterObjectsForPermissions'));
	}//end testThereIsNoPostLoadReadFilter()

	/**
	 * Whether the conditions narrow the list to the caller's own rows and nothing else.
	 *
	 * @param array{bypass: bool, conditions: array<int, string>} $result The read conditions.
	 *
	 * @return bool True when every condition names the owner column.
	 */
	private function ownRowsOnly(array $result): bool {
		if ($result['bypass'] === true || $result['conditions'] === []) {
			return false;
		}

		foreach ($result['conditions'] as $condition) {
			if (str_contains($condition, 'owner') === false) {
				return false;
			}
		}

		return true;
	}//end ownRowsOnly()
}//end class
