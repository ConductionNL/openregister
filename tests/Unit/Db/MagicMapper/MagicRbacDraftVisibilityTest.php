<?php

/**
 * Decision 180: a draft answers to its owner only, on every list and read path, unless the schema says otherwise.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\AliasedRows;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate;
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
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;

/**
 * The raw-SQL emitter carries the draft clause beside the owner admit; an admin and an opted-in schema do not.
 *
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler
 * @uses \OCA\OpenRegister\Service\Object\DraftStatusPolicy
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacResolvers
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\Object\PermissionHandler
 * @uses \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\ObjectScopeResolver
 * @uses   \OCA\OpenRegister\Service\Rbac\RuleColumns
 * @uses   \OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings
 * @uses \OCA\OpenRegister\Service\Rbac\StoredRuleBlocks
 * @uses \OCA\OpenRegister\Db\MagicMapper\AliasedRows
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacAccessCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacMatchSql
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Service\Rbac\AuthorizationColumn
 * @uses \OCA\OpenRegister\Service\Rbac\GrantedRows
 * @uses \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Service\Rbac\RbacCollaborators
 * @uses \OCA\OpenRegister\Service\Rbac\RbacFallbacks
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValueRules
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses \OCA\OpenRegister\Service\Authorization\AuthorizationBlock
 * @uses \OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate
 * @uses \OCA\OpenRegister\Service\Rbac\ClassificationCaller
 * @uses \OCA\OpenRegister\Service\Rbac\ClassificationListTerm
 * @uses \OCA\OpenRegister\Service\Rbac\ClassificationClearances
 * @uses \OCA\OpenRegister\Service\Rbac\ClearanceResolver
 * @uses \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower
 * @uses \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses \OCA\OpenRegister\Service\SystemOperationContext
 * @uses \OCA\OpenRegister\Service\Rbac\NarrowedAuthorization
 */
class MagicRbacDraftVisibilityTest extends TestCase {

	/**
	 * A handler for a caller in groups.
	 *
	 * @param array<string> $groups The caller's groups.
	 */
	private function handlerFor(string $userId, array $groups = [], ?MagicMetadataColumnHealer $healer = null): MagicRbacHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		// Nextcloud's own administrator check, as it answers inside allowed_admin_ranges.
		$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $userSession,
				groupManager: $groupManager,
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(
				appConfig: $this->createMock(IAppConfig::class),
				denyEnforcementMode: null,
				metadataColumns: $healer
			),
			support: new MagicRbacSupport(
				conditionMatcher: $this->createMock(ConditionMatcher::class),
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger()
			),
			resolvers: new RbacResolvers(objectScopeResolver: null, objectGrantResolver: null, denyResolver: new DenyResolver(new DenyEntryMatcher()))
		);
	}//end handlerFor()

	/**
	 * A schema with a block and configuration.
	 *
	 * @param array<string, mixed> $authorization The block.
	 * @param array<string, mixed> $configuration The configuration.
	 */
	private function schema(array $authorization, array $configuration = []): Schema {
		$schema = new Schema();
		$schema->setId(3301);
		$schema->setAuthorization($authorization);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * Others' drafts are hidden; the owner admit stays beside the clause, so the owner keeps their own.
	 */
	public function testOthersDraftsAreHiddenAndTheOwnerKeepsTheirs(): void {
		$predicate = (string)(new RbacRowPredicate($this->handlerFor('alice', ['behandelaars'])))->forCall((new RbacAccessCall(schema: $this->schema(['read' => ['behandelaars']]))));

		$this->assertStringContainsString("(_status IS NULL OR _status <> 'draft')", $predicate);
		$this->assertStringContainsString("_owner = 'alice'", $predicate);
	}//end testOthersDraftsAreHiddenAndTheOwnerKeepsTheirs()

	/**
	 * An open schema (no authorization) still hides other people's drafts.
	 */
	public function testAnOpenSchemaStillHidesOthersDrafts(): void {
		$predicate = (string)(new RbacRowPredicate($this->handlerFor('bob')))->forCall((new RbacAccessCall(schema: $this->schema([]))));

		$this->assertStringContainsString("_status <> 'draft'", $predicate);
	}//end testAnOpenSchemaStillHidesOthersDrafts()

	/**
	 * A table that could not be given its `_status` column cannot hold a draft: the predicate leaves it out, and keeps it for a healthy table.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-table-that-cannot-be-healed-degrades-quietly-req-mth-002
	 */
	public function testADegradedTableGetsNoDraftPredicate(): void {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturnCallback(
			static fn (string $table): array => ($table === 'openregister_table_1_2' ? ['_status'] : [])
		);
		$handler = $this->handlerFor('alice', ['behandelaars'], $healer);
		$schema = $this->schema(['read' => ['behandelaars']]);

		$degraded = (string)(new RbacRowPredicate($handler))->forCall((new RbacAccessCall(schema: $schema))->onTable('openregister_table_1_2'));
		$this->assertStringNotContainsString('_status', $degraded);
		$this->assertStringContainsString("_owner = 'alice'", $degraded);

		$healthy = (string)(new RbacRowPredicate($handler))->forCall((new RbacAccessCall(schema: $schema))->onTable('openregister_table_1_3'));
		$this->assertStringContainsString("(_status IS NULL OR _status <> 'draft')", $healthy);

		// A caller that names no table keeps the predicate: narrower, so safe.
		$unnamed = (string)(new RbacRowPredicate($handler))->forCall((new RbacAccessCall(schema: $schema)));
		$this->assertStringContainsString('_status', $unnamed);

		$aliased = $handler->buildRbacPredicateForAlias(schema: $schema, rows: new AliasedRows(alias: 'rel0', tableName: 'openregister_table_1_2'));
		$this->assertStringNotContainsString('_status', $aliased);
	}//end testADegradedTableGetsNoDraftPredicate()

	/**
	 * A schema with draftsVisible shows drafts to everyone who may read; an admin is never restricted.
	 */
	public function testOptInAndAdminSeeDrafts(): void {
		$optedIn = (string)(new RbacRowPredicate($this->handlerFor('bob', ['behandelaars'])))->forCall((new RbacAccessCall(schema: $this->schema(['read' => ['behandelaars']], ['draftsVisible' => true]))));
		$this->assertStringNotContainsString('_status', $optedIn);

		$this->assertNull((new RbacRowPredicate($this->handlerFor('root', ['admin'])))->forCall((new RbacAccessCall(schema: $this->schema(['read' => ['behandelaars']])))));
	}//end testOptInAndAdminSeeDrafts()
}//end class
