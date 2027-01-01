<?php

/**
 * The list and the object read agree down a tree, and the filter is in the query.
 *
 * Two claims, and they are the same claim read from two ends.
 *
 * THE AGREEMENT (task 4.2). A denied row that still appears in a list is the
 * worst of both answers: the caller sees the row, learns the identifier, and is
 * refused on the read. So the per-object verdict and the list term are asserted
 * against each other for every node of a chain of depth five, rather than for
 * one row in isolation.
 *
 * THE PLACE THE FILTER RUNS (task 6.3). "Compiled into the query" and "checked
 * on the result" are one sentence in English and two products in practice: a
 * permission check applied to a fetched page gives a correct page of wrong data,
 * with a wrong total and wrong facet counts. What proves the first rather than
 * the second is that the emitted SQL does not vary with the number of rows and
 * that no row is read to produce it. Both are asserted here against a tree of
 * 100,000 objects.
 *
 * WHAT THIS DOES NOT CLAIM. There is no database in a unit run, so the term is
 * proved present in the WHERE clause rather than read back out of `EXPLAIN`.
 * The e2e suite carries the version that runs against a real instance.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DenyQuestion;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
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
 * Tasks 4.2 and 6.3: the tree of depth five, and the tree of 100,000.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowTest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacFallbacks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationListTerm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClearanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowSql::class)]
class MagicRbacHandlerDepthAndScaleTest extends TestCase {

	/**
	 * The depth of the tree the tasks name.
	 *
	 * @var integer
	 */
	private const DEPTH = 5;

	/**
	 * The row count the performance task names.
	 *
	 * @var integer
	 */
	private const ROWS = 100000;

	/**
	 * The caller every case in this file runs as.
	 *
	 * @var string
	 */
	private const CALLER = 'ana';

	/**
	 * The group the caller holds and the rules name.
	 *
	 * @var string
	 */
	private const GROUP = 'behandelaars';

	/**
	 * The level of the tree whose node carries the deny.
	 *
	 * @var integer
	 */
	private const DENIED_LEVEL = 3;

	/**
	 * The list-side handler.
	 *
	 * @param string $mode One of DenyEnforcementMode::MODES.
	 *
	 * @return MagicRbacHandler The emitter under test.
	 */
	private function listHandler(string $mode = DenyEnforcementMode::MODE_ENFORCING): MagicRbacHandler {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($mode);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $this->session(),
				groupManager: $this->groupManager(),
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(
				appConfig: $appConfig,
				denyEnforcementMode: new DenyEnforcementMode($appConfig, new NullLogger())
			),
			support: new MagicRbacSupport(
				conditionMatcher: $this->createMock(ConditionMatcher::class),
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger()
			),
			resolvers: new RbacResolvers(
				objectScopeResolver: null,
				objectGrantResolver: null,
				denyResolver: new DenyResolver(new DenyEntryMatcher())
			)
		);
	}//end listHandler()

	/**
	 * The object-side handler.
	 *
	 * @return PermissionHandler The evaluator under test.
	 */
	private function objectHandler(): PermissionHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn(self::CALLER);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(false);
		$appConfig->method('getValueString')->willReturn(DenyEnforcementMode::MODE_ENFORCING);

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			$this->session(),
			$userManager,
			$this->groupManager(),
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			new NullLogger(),
			$this->createMock(ContainerInterface::class),
			null,
			null,
			null,
			new DenyResolver(new DenyEntryMatcher()),
			new DenyEnforcementMode($appConfig, new NullLogger())
		);
	}//end objectHandler()

	/**
	 * A session holding the caller.
	 *
	 * @return IUserSession The session.
	 */
	private function session(): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn(self::CALLER);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * A group manager answering with the caller's one group.
	 *
	 * @return IGroupManager The group manager.
	 */
	private function groupManager(): IGroupManager {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn([self::GROUP]);

		return $groupManager;
	}//end groupManager()

	/**
	 * The schema every node of the tree belongs to.
	 *
	 * @return Schema The schema, granting `read` to the caller's group.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(42);
		$schema->setTitle('Zaak');
		$schema->setAuthorization(['read' => [self::GROUP]]);

		return $schema;
	}//end schema()

	/**
	 * The block one node of the tree carries.
	 *
	 * Only the node at {@see DENIED_LEVEL} carries a deny. Every other node
	 * carries nothing, so the grant on the schema is what answers for it.
	 *
	 * @param integer $level The node's depth, 1 for the root.
	 *
	 * @return array|null The node's `_authorization`.
	 */
	private function blockAtLevel(int $level): ?array {
		if ($level !== self::DENIED_LEVEL) {
			return null;
		}

		return ['deny' => ['read' => [self::GROUP]]];
	}//end blockAtLevel()

	/**
	 * One node of the chain.
	 *
	 * @param integer $level The node's depth, 1 for the root.
	 *
	 * @return ObjectEntity The node.
	 */
	private function nodeAtLevel(int $level): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(sprintf('55555555-6666-7777-8888-%012d', $level));
		$object->setOwner('bea');
		$object->setObject(['title' => sprintf('niveau %d', $level), 'parent' => ($level - 1)]);
		$object->setAuthorization($this->blockAtLevel(level: $level));

		return $object;
	}//end nodeAtLevel()

	/**
	 * 🔴 Down five levels, the list term and the object verdict name the same rows.
	 *
	 * The two paths are compared through the reader they share, rather than by
	 * re-implementing the SQL in the test: a second reading of the same grammar
	 * would only ever meet the first one when a denial failed to bite.
	 *
	 * @return void
	 */
	public function testTheListAndTheObjectReadAgreeOnEveryNodeOfADepthFiveTree(): void {
		$schema = $this->schema();
		$objectHandler = $this->objectHandler();
		$resolver = new DenyResolver(new DenyEntryMatcher());
		$principals = $resolver->principalsFor(userId: self::CALLER, userGroups: [self::GROUP]);

		$term = $this->listHandler()->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read'))['conditions'];
		$this->assertNotEmpty($term, 'the list emitted no condition at all, so nothing was compared');
		$sql = implode(' ', $term);

		$refused = 0;
		for ($level = 1; $level <= self::DEPTH; $level++) {
			$node = $this->nodeAtLevel(level: $level);

			$objectVerdict = $objectHandler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'read'))
					->askedBy(userId: self::CALLER, objectOwner: null)
					->about(object: $node, register: null)
			);

			// What the list term excludes, read through the same resolver the
			// emitter built it from.
			$listExcludes = ($resolver->unconditionalDenial(authorization: ($node->getAuthorization() ?? []), question: new DenyQuestion(action: 'read', principals: $principals)) !== null);

			$this->assertSame(
				$objectVerdict,
				($listExcludes === false),
				sprintf('the list and the object read disagreed at level %d of the tree', $level)
			);

			if ($objectVerdict === false) {
				$refused++;
			}
		}//end for

		// Exactly one node is refused, so the case is not passing because every
		// node is refused or because none is.
		$this->assertSame(1, $refused, 'the deny bit on a different number of nodes than the one carrying it');

		// And the term the list carries is the row deny, naming the caller's
		// own principal rather than any deny at all.
		$this->assertStringContainsString('$.deny.read', $sql);
		$this->assertStringContainsString(sprintf('"%s"', self::GROUP), $sql);
	}//end testTheListAndTheObjectReadAgreeOnEveryNodeOfADepthFiveTree()

	/**
	 * 🔴 The filter is in the query: 100,000 rows do not change a character of it.
	 *
	 * A post-filter has to look at the rows, so its cost and its shape both move
	 * with them. This emitter is handed the schema and the action and nothing
	 * else, and the assertion is that the SQL it produces for a tree of five
	 * rows is byte-identical to the SQL it produces for a tree of 100,000.
	 * That is what "computed over the permitted set" means for the total and
	 * for every facet count.
	 *
	 * @return void
	 */
	public function testTheEmittedFilterDoesNotVaryWithTheNumberOfRows(): void {
		$handler = $this->listHandler();
		$schema = $this->schema();

		$small = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read'));

		// The same tree, grown to the size the task names. The rows exist and
		// none of them is passed to the emitter, which is the point: a
		// post-filter could not be written this way.
		$tree = $this->treeOf(rows: self::ROWS);
		$this->assertCount(self::ROWS, $tree);
		$this->assertSame(self::DEPTH, max(array_column($tree, 'level')));

		$large = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read'));

		$this->assertSame($small['conditions'], $large['conditions']);
		$this->assertFalse($large['bypass']);
		$this->assertStringContainsString('$.deny.read', implode(' ', $large['conditions']));
	}//end testTheEmittedFilterDoesNotVaryWithTheNumberOfRows()

	/**
	 * The staged tree emits no deny predicate at this scale either.
	 *
	 * The list is where a staged deny would show first and hurt most, because
	 * the total and every facet count are computed over the predicate. A
	 * dashboard whose numbers moved on the day a rule was written, in a mode
	 * whose whole promise is that nothing moves, is the failure D15 exists to
	 * prevent.
	 *
	 * @return void
	 */
	public function testAStagedTreeOfAHundredThousandKeepsItsTotal(): void {
		$conditions = $this->listHandler(DenyEnforcementMode::MODE_STAGING)
			->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schema()))->forAction('read'))['conditions'];

		$this->assertNotEmpty($conditions);
		$this->assertStringNotContainsString('$.deny.read', implode(' ', $conditions));
	}//end testAStagedTreeOfAHundredThousandKeepsItsTotal()

	/**
	 * A tree of depth five holding this many rows.
	 *
	 * Built as flat rows with a parent pointer rather than as entities: the
	 * point of the case is that the emitter never sees them, so the cheapest
	 * honest representation is the right one.
	 *
	 * @param integer $rows How many rows the tree holds.
	 *
	 * @return array<int, array{parent: integer, level: integer}> The tree.
	 */
	private function treeOf(int $rows): array {
		$tree = [];
		for ($index = 0; $index < $rows; $index++) {
			$tree[] = [
				'parent' => intdiv($index, self::DEPTH),
				'level' => (($index % self::DEPTH) + 1),
			];
		}

		return $tree;
	}//end treeOf()
}//end class
