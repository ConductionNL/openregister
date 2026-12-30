<?php

/**
 * The shipped destruction-list register keeps its lists to the archivist
 * group and administrators: the generic objects API answers a signed-in
 * user outside that group with a refusal (403) on read and on write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Controller\ArchivalController;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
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
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionClassConstant;
use RuntimeException;

#[CoversNothing]
class DestructionListAuthorizationTest extends TestCase {

	/**
	 * The shipped descriptor.
	 *
	 * @return array<string, mixed>
	 */
	private static function descriptor(): array {
		return json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/destruction_list_register.json'), true);
	}//end descriptor()

	/**
	 * A permission handler on a default (default-open) instance, for a user in the given groups.
	 *
	 * @param array<int, string> $groups The user's groups.
	 *
	 * @return array{0: PermissionHandler, 1: Schema}
	 */
	private function handlerFor(array $groups): array {
		$descriptor = self::descriptor();

		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('destructionList');
		$schema->setAuthorization($descriptor['components']['schemas']['destructionList']['authorization'] ?? null);

		$register = new Register();
		$register->setId(10);
		$register->setAuthorization($descriptor['components']['registers']['destruction-lists']['authorization'] ?? null);
		$register->setConfiguration([]);

		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($user);
		$groupManager = $this->createStub(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$registers = $this->createStub(RegisterMapper::class);
		$registers->method('getFirstRegisterWithSchema')->willReturn(10);
		$registers->method('find')->willReturn($register);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($registers) {
				if ($class === RegisterMapperInterface::class || $class === RegisterMapper::class) {
					return $registers;
				}

				throw new RuntimeException('Not available');
			}
		);

		// Default instance: enforce_default_closed is off, every other flag at its default.
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default=false): bool => $default
		);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $default
		);

		$handler = PermissionHandlerFactory::create(
			userSession: $session,
			userManager: $users,
			groupManager: $groupManager,
			schemaMapper: $this->createStub(SchemaMapper::class),
			objectEntityMapper: $this->createStub(MagicMapper::class),
			conditionMatcher: $this->createStub(ConditionMatcher::class),
			appConfig: $appConfig,
			logger: new NullLogger(),
			container: $container,
		);

		return [$handler, $schema];
	}//end handlerFor()

	/**
	 * Whether the handler lets alice perform an action on the schema.
	 *
	 * @param PermissionHandler $handler The handler.
	 * @param Schema            $schema  The schema.
	 * @param string            $action  The action.
	 *
	 * @return bool
	 */
	private static function allows(PermissionHandler $handler, Schema $schema, string $action): bool {
		return $handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: $action))->askedBy(userId: 'alice', objectOwner: null));
	}//end allows()

	/**
	 * The descriptor names the group the archival endpoints require, on the register and the schema.
	 *
	 * @return void
	 */
	public function testTheDescriptorNamesTheArchivistGroup(): void {
		$group      = (new ReflectionClassConstant(\OCA\OpenRegister\Controller\Support\ArchivalAccess::class, 'ARCHIVIST_GROUP'))->getValue();
		$descriptor = self::descriptor();
		$blocks     = [
			'schema'   => $descriptor['components']['schemas']['destructionList']['authorization'],
			'register' => $descriptor['components']['registers']['destruction-lists']['authorization'],
		];

		foreach ($blocks as $where => $auth) {
			foreach (['read', 'create', 'update', 'delete'] as $action) {
				$this->assertSame([$group, 'admin'], $auth[$action], $where . ' ' . $action);
			}
		}
	}//end testTheDescriptorNamesTheArchivistGroup()

	/**
	 * A signed-in user outside the archivist group may neither read nor change a list.
	 *
	 * @return void
	 */
	public function testANonArchivistIsRefusedReadAndWrite(): void {
		[$handler, $schema] = $this->handlerFor(groups: ['users']);

		foreach (['read', 'create', 'update', 'delete'] as $action) {
			$this->assertFalse(self::allows($handler, $schema, $action), $action);
		}
	}//end testANonArchivistIsRefusedReadAndWrite()

	/**
	 * An archivist and an administrator may read and change a list.
	 *
	 * @return void
	 */
	public function testAnArchivistAndAnAdminAreAllowed(): void {
		foreach ([['archivaris'], ['admin']] as $groups) {
			[$handler, $schema] = $this->handlerFor(groups: $groups);
			foreach (['read', 'update'] as $action) {
				$this->assertTrue(self::allows($handler, $schema, $action), $groups[0] . ' ' . $action);
			}
		}
	}//end testAnArchivistAndAnAdminAreAllowed()
}//end class
