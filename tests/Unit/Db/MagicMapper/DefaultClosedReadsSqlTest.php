<?php

/**
 * The SQL filter of a list honours `enforce_default_closed_reads` on a schema without rules (#2432).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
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

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\AliasedRows;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Without the flag a schema without rules lists every non-private row; with it, only the caller's own.
 */
final class DefaultClosedReadsSqlTest extends TestCase {

	/**
	 * A handler for the signed-in non-admin `user1`.
	 *
	 * @param bool $closeReads The value of enforce_default_closed_reads.
	 *
	 * @return MagicRbacHandler
	 */
	private function handler(bool $closeReads): MagicRbacHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['users']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => ($key === 'enforce_default_closed_reads') ? $closeReads : $default
		);
		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('resolveDynamicValue')->willReturnArgument(0);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(userSession: $session, groupManager: $groups, userManager: $this->createMock(IUserManager::class)),
			settings: new MagicRbacSettings(appConfig: $appConfig),
			support: new MagicRbacSupport(conditionMatcher: $matcher, container: $this->createMock(ContainerInterface::class), logger: new NullLogger()),
			resolvers: new RbacResolvers(objectScopeResolver: null, objectGrantResolver: null, denyResolver: new DenyResolver(new DenyEntryMatcher()))
		);
	}//end handler()

	/**
	 * The list predicate for a schema without an authorization block.
	 *
	 * @param bool $closeReads The value of enforce_default_closed_reads.
	 *
	 * @return string
	 */
	private function predicate(bool $closeReads): string {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setAuthorization(null);

		return $this->handler(closeReads: $closeReads)->buildRbacPredicateForAlias(schema: $schema, rows: new AliasedRows(alias: 't', action: 'read'));
	}//end predicate()

	public function testWithoutTheFlagTheNonPrivateRowsAreListed(): void {
		$open = $this->predicate(closeReads: false);

		self::assertStringContainsString("t._owner = 'user1'", $open);
		self::assertStringContainsString("'$.scope'", $open, 'a non-private row of anyone is admitted');
		self::assertNotSame($this->predicate(closeReads: true), $open);
	}//end testWithoutTheFlagTheNonPrivateRowsAreListed()

	public function testWithTheFlagOnlyTheCallersOwnRowsAreListed(): void {
		$closed = $this->predicate(closeReads: true);

		self::assertStringContainsString("t._owner = 'user1'", $closed);
		self::assertStringNotContainsString("'$.scope'", $closed, 'no row of another owner is admitted');
	}//end testWithTheFlagOnlyTheCallersOwnRowsAreListed()
}//end class
