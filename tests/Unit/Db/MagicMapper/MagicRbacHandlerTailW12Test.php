<?php

/**
 * MagicRbacHandler tails: `enforce_default_closed_reads` on the query-builder path,
 * and an unreadable `enforce_default_closed_reads` flag.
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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\AliasedRows;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Db\MagicMapper\RbacFilterCall;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacAccessCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacFilterCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacMatchSql
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacResolvers
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses \OCA\OpenRegister\Service\Authorization\AuthorizationBlock
 * @uses \OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate
 * @uses \OCA\OpenRegister\Service\Object\DraftStatusPolicy
 * @uses \OCA\OpenRegister\Service\Rbac\AuthorizationColumn
 * @uses \OCA\OpenRegister\Service\Rbac\ClassificationCaller
 * @uses \OCA\OpenRegister\Service\Rbac\ClassificationListTerm
 * @uses \OCA\OpenRegister\Service\Rbac\ClassificationClearances
 * @uses \OCA\OpenRegister\Service\Rbac\ClearanceResolver
 * @uses \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\GrantedRows
 * @uses \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Service\Rbac\NarrowedAuthorization
 * @uses \OCA\OpenRegister\Service\Rbac\ObjectScopeResolver
 * @uses \OCA\OpenRegister\Service\Rbac\RbacCollaborators
 * @uses \OCA\OpenRegister\Service\Rbac\RbacFallbacks
 * @uses \OCA\OpenRegister\Db\MagicMapper\AliasedRows
 */
final class MagicRbacHandlerTailW12Test extends TestCase {

	private function schemaWithoutRules(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('unmarked');
		$schema->setAuthorization(null);
		return $schema;
	}//end schemaWithoutRules()

	public function testTheCloseReadsFlagNarrowsTheQueryToTheCallersOwnRows(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['users']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => ($key === 'enforce_default_closed_reads') ? true : $default
		);

		$handler = new MagicRbacHandler(
			identity: new MagicMapperIdentity(userSession: $session, groupManager: $groups, userManager: $this->createMock(IUserManager::class)),
			settings: new MagicRbacSettings(appConfig: $appConfig),
			support: new MagicRbacSupport(conditionMatcher: $this->createMock(ConditionMatcher::class), container: $this->createMock(ContainerInterface::class), logger: new NullLogger()),
			resolvers: new RbacResolvers(objectScopeResolver: null, objectGrantResolver: null, denyResolver: new DenyResolver(new DenyEntryMatcher()))
		);

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($left, $right): string => $left . '=' . $right);
		$composite = $this->createMock(ICompositeExpression::class);
		$orTerms = [];
		$expr->method('orX')->willReturnCallback(
			static function (...$terms) use (&$orTerms, $composite): ICompositeExpression {
				$orTerms = $terms;
				return $composite;
			}
		);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => (string)$value);
		$qb->method('createFunction')->willReturnArgument(0);
		$where = [];
		$qb->method('andWhere')->willReturnCallback(
			static function (...$predicates) use (&$where, $qb) {
				$where = array_merge($where, $predicates);
				return $qb;
			}
		);

		$handler->applyRbacFilters((new RbacFilterCall(qb: $qb, schema: $this->schemaWithoutRules(7)))->forAction('read'));

		$this->assertSame([$composite], $where, 'one OR of the admitting terms is added');
		$this->assertContains('t._owner=user1', $orTerms);
		foreach ($orTerms as $term) {
			$this->assertStringNotContainsString('$.scope', (string)$term, 'no non-private row of another owner is admitted');
		}
	}//end testTheCloseReadsFlagNarrowsTheQueryToTheCallersOwnRows()

	public function testAnUnreadableCloseReadsFlagLeavesTheSchemaOpen(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['users']);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static function (string $app, string $key, bool $default = false): bool {
				if ($key === 'enforce_default_closed_reads') {
					throw new \RuntimeException('config table unavailable');
				}

				return $default;
			}
		);
		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('resolveDynamicValue')->willReturnArgument(0);

		$handler = new MagicRbacHandler(
			identity: new MagicMapperIdentity(userSession: $session, groupManager: $groups, userManager: $this->createMock(IUserManager::class)),
			settings: new MagicRbacSettings(appConfig: $appConfig),
			support: new MagicRbacSupport(conditionMatcher: $matcher, container: $this->createMock(ContainerInterface::class), logger: new NullLogger()),
			resolvers: new RbacResolvers(objectScopeResolver: null, objectGrantResolver: null, denyResolver: new DenyResolver(new DenyEntryMatcher()))
		);

		$predicate = $handler->buildRbacPredicateForAlias(schema: $this->schemaWithoutRules(7), rows: new AliasedRows(alias: 't', action: 'read'));

		self::assertStringContainsString("t._owner = 'user1'", $predicate);
		self::assertStringContainsString("'$.scope'", $predicate, 'a failed flag read does not close the schema');
	}//end testAnUnreadableCloseReadsFlagLeavesTheSchemaOpen()
}//end class
