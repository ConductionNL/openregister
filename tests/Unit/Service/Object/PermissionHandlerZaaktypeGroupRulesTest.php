<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A schema's authorization block names the four verbs create, read, update and delete; a group named on
 * every verb may use all four and a user outside it is refused on each, with the message the scenarios name.
 *
 *
 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-define-full-crud-access-for-a-group-on-a-zaaktype
 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-deny-access-to-unauthorized-users-for-a-zaaktype
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
class PermissionHandlerZaaktypeGroupRulesTest extends TestCase {

	private const VERBS = ['create', 'read', 'update', 'delete'];

	private PermissionHandler $handler;

	private IUserSession&MockObject $userSession;

	private IUserManager&MockObject $userManager;

	private IGroupManager&MockObject $groupManager;

	protected function setUp(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) {
				throw new \RuntimeException('Not available: ' . $class);
			}
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(true);

		$this->handler = PermissionHandlerFactory::create(
			$this->userSession,
			$this->userManager,
			$this->groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			$this->createMock(LoggerInterface::class),
			$container
		);
	}

	private function signIn(string $uid, array $groups): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->userManager->method('get')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn($groups);
	}

	private function schemaNaming(string $group): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setTitle('vergunningen');
		$schema->setAuthorization(array_fill_keys(self::VERBS, [$group]));

		return $schema;
	}

	public function testAGroupNamedOnEveryVerbMayUseAllFour(): void {
		$this->signIn('behandelaar', ['vth-behandelaars']);
		$schema = $this->schemaNaming(group: 'vth-behandelaars');

		foreach (self::VERBS as $verb) {
			$this->assertTrue($this->handler->hasPermission(ask: new PermissionAsk(schema: $schema, action: $verb)), $verb);
			$this->handler->checkPermission($schema, $verb, new PermissionCheckOptions(userId: 'behandelaar'));
		}
	}

	public function testAUserOutsideTheGroupIsRefusedOnEveryVerbWithTheSameMessage(): void {
		$this->signIn('medewerker', ['medewerkers']);
		$schema = $this->schemaNaming(group: 'vth-behandelaars');

		foreach (self::VERBS as $verb) {
			$this->assertFalse($this->handler->hasPermission(ask: new PermissionAsk(schema: $schema, action: $verb)), $verb);
			try {
				$this->handler->checkPermission($schema, $verb, new PermissionCheckOptions(userId: 'medewerker'));
				$this->fail('The ' . $verb . ' check let a user outside the group through.');
			} catch (NotAuthorizedException $e) {
				$this->assertStringContainsString('does not have permission', $e->getMessage(), $verb);
			}
		}
	}
}//end class
