<?php

/**
 * The `enforce_default_closed_reads` opt-in closes read and list on a schema without rules (#2432).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-operator-can-close-reads-on-schemas-without-rules
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads on a schema without rules: open by default, owner-and-admin only with the flag, untouched by `public: true`.
 */
final class DefaultClosedReadsTest extends TestCase {

	/**
	 * A handler for a signed-in non-admin `user1`, with the read flag as given.
	 *
	 * @param bool $closeReads The value of enforce_default_closed_reads.
	 *
	 * @return PermissionHandler
	 */
	private function handler(bool $closeReads): PermissionHandler {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static function (string $app, string $key, bool $default = false) use ($closeReads): bool {
				if ($key === PermissionHandler::CONFIG_ENFORCE_DEFAULT_CLOSED_READS) {
					return $closeReads;
				}

				return $default;
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['users']);

		$register = new Register();
		$register->setId(10);
		$register->setAuthorization(null);
		$register->setConfiguration([]);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('getFirstRegisterWithSchema')->willReturn(10);
		$registers->method('find')->willReturn($register);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($registers) {
				if ($class === RegisterMapperInterface::class) {
					return $registers;
				}

				throw new \RuntimeException('Not available: ' . $class);
			}
		);

		return PermissionHandlerFactory::create(
			userSession: $session,
			userManager: $users,
			groupManager: $groups,
			schemaMapper: $this->createMock(SchemaMapper::class),
			objectEntityMapper: $this->createMock(MagicMapper::class),
			conditionMatcher: $this->createMock(ConditionMatcher::class),
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
			container: $container,
			eventDispatcher: null
		);
	}//end handler()

	/**
	 * A schema with the given authorization.
	 *
	 * @param array|null $authorization The block.
	 *
	 * @return Schema
	 */
	private function schema(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setTitle('Leerling');
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schema()

	public function testReadsStayOpenWithoutTheFlag(): void {
		$handler = $this->handler(closeReads: false);

		self::assertTrue($handler->hasPermission(ask: new PermissionAsk(schema: $this->schema(null), action: 'read')));
		self::assertTrue($handler->hasPermission(ask: new PermissionAsk(schema: $this->schema(null), action: 'list')));
	}//end testReadsStayOpenWithoutTheFlag()

	public function testTheFlagClosesReadsToANonOwner(): void {
		$handler = $this->handler(closeReads: true);

		self::assertFalse($handler->hasPermission(ask: new PermissionAsk(schema: $this->schema(null), action: 'read')));
		self::assertFalse($handler->hasPermission(ask: new PermissionAsk(schema: $this->schema(null), action: 'list')));
	}//end testTheFlagClosesReadsToANonOwner()

	public function testTheOwnerStillReadsTheirOwnObject(): void {
		$ask = (new PermissionAsk(schema: $this->schema(null), action: 'read'))->askedBy(userId: 'user1', objectOwner: 'user1');

		self::assertTrue($this->handler(closeReads: true)->hasPermission(ask: $ask));
	}//end testTheOwnerStillReadsTheirOwnObject()

	public function testTheReadFlagDoesNotCloseWrites(): void {
		self::assertTrue($this->handler(closeReads: true)->hasPermission(ask: new PermissionAsk(schema: $this->schema(null), action: 'create')));
	}//end testTheReadFlagDoesNotCloseWrites()

	public function testAPublicOptInStaysReadable(): void {
		self::assertTrue($this->handler(closeReads: true)->hasPermission(ask: new PermissionAsk(schema: $this->schema(['public' => true]), action: 'read')));
	}//end testAPublicOptInStaysReadable()
}//end class
