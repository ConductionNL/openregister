<?php

/**
 * PermissionHandlerShippedConfigurationTest
 *
 * A write verb on a Default Organisation row the caller reads only as shipped
 * configuration is refused for every path that asks the permission handler.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional mocks and factory arguments.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Service\Object\PermissionHandler
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Kernel\Context\SystemOperationContext
 * @uses   \OCA\OpenRegister\Kernel\Context\AnonymousEvaluationContext
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheck
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses   \OCA\OpenRegister\Service\Rbac\GrantConstraints
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleEntries
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleRequest
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses   \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Service\Authorization\AuthorizationBlock
 * @uses \OCA\OpenRegister\Service\Object\DenialQuestion
 * @uses \OCA\OpenRegister\Service\Rbac\ObjectScopeResolver
 * @uses \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower
 * @uses \OCA\OpenRegister\Service\Rbac\UndecidablePosture
 * @uses \OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate
 * @uses \OCA\OpenRegister\Service\Rbac\GrantLookup
 * @uses \OCA\OpenRegister\Service\Rbac\ReadRuleTenancy
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses   \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses \OCA\OpenRegister\Service\Rbac\NarrowedAuthorization
 */
class PermissionHandlerShippedConfigurationTest extends TestCase {

	/**
	 * A handler for signed-in `mallory` (group `editors`), whose mapper reads every row as shipped configuration or not.
	 *
	 * @param bool $shipped Whether the mapper answers that the row is read only as shipped configuration.
	 *
	 * @return PermissionHandler
	 */
	private function handler(bool $shipped): PermissionHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('mallory');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['editors']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => $default
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not available'));
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('readsOnlyAsShippedConfiguration')->willReturn($shipped);

		return PermissionHandlerFactory::create(
			$session,
			$users,
			$groups,
			$this->createMock(SchemaMapper::class),
			$mapper,
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			new NullLogger(),
			$container
		);
	}//end handler()

	/**
	 * Ask a verb on a stored row owned by `alice`, of a schema that lets editors do everything.
	 *
	 * @param PermissionHandler $handler The handler.
	 * @param string            $action  The verb.
	 * @param string|null       $userId  Who the question is for; null for the session caller.
	 *
	 * @return bool The verdict.
	 */
	private static function ask(PermissionHandler $handler, string $action, ?string $userId = null): bool {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setAuthorization(['read' => ['editors'], 'update' => ['editors'], 'delete' => ['editors'], 'lock' => ['editors']]);
		$row = new ObjectEntity();
		$row->setUuid('case-type-1');
		$row->setSchema('5');
		$row->setOwner('alice');
		$row->setOrganisation('org-default');

		return $handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $action))
				->askedBy(userId: $userId, objectOwner: 'alice')
				->about(object: $row, register: null)
		);
	}//end ask()

	public function testAnUpdateOfShippedConfigurationFromAnotherOrganisationIsRefused(): void {
		$this->assertFalse(self::ask(handler: $this->handler(shipped: true), action: 'update'));
	}

	public function testADeleteOfShippedConfigurationFromAnotherOrganisationIsRefused(): void {
		$this->assertFalse(self::ask(handler: $this->handler(shipped: true), action: 'delete'));
	}

	public function testReadingShippedConfigurationStaysAllowed(): void {
		$this->assertTrue(self::ask(handler: $this->handler(shipped: true), action: 'read'));
	}

	public function testARowInsideTheCallersOrganisationsIsLeftToTheRules(): void {
		$this->assertTrue(self::ask(handler: $this->handler(shipped: false), action: 'update'));
		$this->assertTrue(self::ask(handler: $this->handler(shipped: false), action: 'delete'));
	}

	public function testAQuestionForAnotherUserIsLeftToTheRules(): void {
		$this->assertTrue(self::ask(handler: $this->handler(shipped: true), action: 'update', userId: 'bob'));
	}
}//end class
