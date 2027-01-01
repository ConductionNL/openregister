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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;

/**
 * The raw-SQL emitter carries the draft clause beside the owner admit; an admin and an opted-in schema do not.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\AliasedRows::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
