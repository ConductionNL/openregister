<?php

/**
 * Existing principals resolve as before, and a principal outside the vocabulary admits nobody (rbac-scopes).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * One schema per principal kind, one caller per verdict.
 *
 * @covers \OCA\OpenRegister\Service\Object\PermissionHandler
 * @uses   \OCA\OpenRegister\Service\Rbac\RoleBlockExpander
 * @uses   \OCA\OpenRegister\Service\Object\DenialQuestion
 * @uses \OCA\OpenRegister\Service\Object\PermissionCheck
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode
 * @uses \OCA\OpenRegister\Service\Rbac\DenyEntryMatcher
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\GrantConstraints
 * @uses \OCA\OpenRegister\Service\Rbac\ObjectScopeResolver
 * @uses \OCA\OpenRegister\Service\SystemOperationContext
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleEntries
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleRequest
 * @uses   \OCA\OpenRegister\Db\JsonArrayColumn
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyQuestion
 * @uses   \OCA\OpenRegister\Service\Rbac\GrantLookup
 * @uses   \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Db\JsonArrayColumn
 * @uses \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses \OCA\OpenRegister\Service\Rbac\DenyQuestion
 * @uses \OCA\OpenRegister\Service\Rbac\GrantLookup
 * @uses \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Service\Rbac\UndecidablePosture
 * @uses \OCA\OpenRegister\Service\Authorization\AuthorizationBlock
 * @uses \OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate
 * @uses \OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration
 * @uses \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower
 * @uses   \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses \OCA\OpenRegister\Service\Rbac\NarrowedAuthorization
 */
class PermissionHandlerPrincipalVocabularyTest extends TestCase {

	/**
	 * Hands out a distinct schema id per schema built in a case.
	 *
	 * The verdict is memoised per request on (user, schema, action, owner,
	 * uuid), so two schemas sharing an id inside one case would have the first
	 * answer for the second and the case would be measuring the memo.
	 *
	 * @var integer
	 */
	private int $schemaCounter = 0;

	/**
	 * Hands out a distinct uuid per object built in a case.
	 *
	 * @var integer
	 */
	private int $objectCounter = 0;

	/**
	 * Reset the counters before every case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->schemaCounter = 700;
		$this->objectCounter = 0;
	}//end setUp()

	/**
	 * A handler for one caller, over one register configuration.
	 *
	 * @param string                   $userId        The caller.
	 * @param string[]                 $groups        The caller's group IDs.
	 * @param array                    $registerRoles The register's role definitions.
	 * @param ObjectGrantResolver|null $grants        The per-object grant resolver, when a case needs one.
	 *
	 * @return PermissionHandler The handler under test, enforcing.
	 */
	private function handlerFor(
		string $userId,
		array $groups,
		array $registerRoles = [],
		?ObjectGrantResolver $grants = null,
	): PermissionHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(false);
		$appConfig->method('getValueString')->willReturn(DenyEnforcementMode::MODE_ENFORCING);

		$logger = new NullLogger();

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			$userSession,
			$userManager,
			$groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			$logger,
			$this->containerWith(registerRoles: $registerRoles),
			null,
			new ObjectScopeResolver(),
			$grants,
			new DenyResolver(matcher: new DenyEntryMatcher()),
			new DenyEnforcementMode(appConfig: $appConfig, logger: $logger)
		);
	}//end handlerFor()

	/**
	 * A container answering with a register that declares these roles.
	 *
	 * @param array $registerRoles The register's role definitions.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerWith(array $registerRoles): ContainerInterface {
		$register = new Register();
		$register->setId(9);
		$register->setTitle('Zaken');
		$register->setSlug('zaken');
		$register->setConfiguration(['roles' => $registerRoles]);

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturn(9);
		$registerMapper->method('find')->willReturn($register);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registerMapper): mixed {
				if ($id === RegisterMapperInterface::class) {
					return $registerMapper;
				}

				throw new \RuntimeException(sprintf('nothing registered for %s', $id));
			}
		);

		return $container;
	}//end containerWith()

	/**
	 * A schema carrying one authorization block.
	 *
	 * @param array|null $authorization The block.
	 *
	 * @return Schema The schema.
	 */
	private function schemaWith(?array $authorization): Schema {
		$this->schemaCounter++;

		$schema = new Schema();
		$schema->setId($this->schemaCounter);
		$schema->setTitle('Zaak');
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schemaWith()

	/**
	 * An object carrying its own block.
	 *
	 * @param array|null $authorization The object's `_authorization`.
	 * @param string     $owner         The object's owner.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectWith(?array $authorization, string $owner = 'bea'): ObjectEntity {
		$this->objectCounter++;

		$object = new ObjectEntity();
		$object->setUuid(sprintf('33333333-4444-5555-6666-%012d', $this->objectCounter));
		$object->setObject(['title' => 'een zaak']);
		$object->setOwner($owner);
		$object->setAuthorization($authorization);

		return $object;
	}//end objectWith()

	/**
	 * A grant resolver answering one verdict per action.
	 *
	 * @param array<string, bool> $byAction The verdict per action.
	 *
	 * @return ObjectGrantResolver The resolver.
	 */
	private function grantsFor(array $byAction): ObjectGrantResolver {
		$grants = $this->createMock(ObjectGrantResolver::class);
		$grants->method('isGranted')->willReturnCallback(
			static fn (mixed $lookup, string $action): bool => ($byAction[$action] ?? false)
		);

		return $grants;
	}//end grantsFor()

	/**
	 * A schema whose read rule admits only an audience the caller is not in.
	 *
	 * @return Schema The schema.
	 */
	private function audienceSchema(): Schema {
		return $this->schemaWith(authorization: ['read' => ['redactie'], 'update' => ['redactie']]);
	}//end audienceSchema()

	/**
	 * Whether a caller in the given groups may read an object of a schema whose read rule is the given list.
	 *
	 * @param array<int, mixed> $readRule The schema's read rule.
	 * @param string            $userId   The caller.
	 * @param string[]          $groups   The caller's groups.
	 * @param bool|null         $inheritFromPublic The schema's inheritFromPublic, when a case sets it.
	 *
	 * @return bool The verdict.
	 */
	private function mayRead(array $readRule, string $userId, array $groups, ?bool $inheritFromPublic=null): bool {
		$handler = $this->handlerFor(userId: $userId, groups: $groups, grants: $this->grantsFor(byAction: []));

		return $handler->hasPermission(
			ask: (new PermissionAsk(schema: $this->schemaWith(authorization: ['read' => $readRule] + ($inheritFromPublic === null ? [] : ['inheritFromPublic' => $inheritFromPublic])), action: 'read'))
				->askedBy(userId: $userId, objectOwner: null)
				->about(object: $this->objectWith(authorization: null), register: null)
		);
	}//end mayRead()

	/**
	 * Public, authenticated, a group and `user:<uid>` each resolve as they did before `private` existed.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/rbac-scopes/spec.md#scenario-existing-principals-are-unaffected
	 *
	 * @return void
	 */
	public function testExistingPrincipalsResolveAsBefore(): void {
		// A group: members in, others out.
		$this->assertTrue($this->mayRead(readRule: ['redactie'], userId: 'ana', groups: ['redactie']));
		$this->assertFalse($this->mayRead(readRule: ['redactie'], userId: 'ana', groups: ['gasten']));

		// A named user: that user in, another user out.
		$this->assertTrue($this->mayRead(readRule: ['user:ana'], userId: 'ana', groups: ['gasten']));
		$this->assertFalse($this->mayRead(readRule: ['user:ana'], userId: 'bea', groups: ['gasten']));

		// Authenticated admits any signed-in caller.
		$this->assertTrue($this->mayRead(readRule: ['authenticated'], userId: 'ana', groups: ['gasten']));

		// Public admits a signed-in caller only while the schema inherits from public, and never when it does not.
		$this->assertTrue($this->mayRead(readRule: ['public'], userId: 'ana', groups: ['gasten'], inheritFromPublic: true));
		$this->assertFalse($this->mayRead(readRule: ['public'], userId: 'ana', groups: ['gasten'], inheritFromPublic: false));
	}//end testExistingPrincipalsResolveAsBefore()

	/**
	 * A rule entry that is no known principal and names no group the caller is in admits nobody.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/rbac-scopes/spec.md#scenario-an-unknown-principal-still-fails-closed
	 *
	 * @return void
	 */
	public function testAnUnknownPrincipalAdmitsNobody(): void {
		foreach (['unknown-kind:ana', 'nobody', 7, null, ['principal' => 'ana']] as $entry) {
			$this->assertFalse(
				$this->mayRead(readRule: [$entry], userId: 'ana', groups: ['gasten', 'redactie']),
				'an unknown principal entry must admit nobody: ' . json_encode($entry)
			);
		}
	}//end testAnUnknownPrincipalAdmitsNobody()
}//end class
