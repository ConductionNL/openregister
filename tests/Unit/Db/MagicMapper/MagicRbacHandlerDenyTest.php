<?php

/**
 * The deny is IN the query, and the list agrees with the object read.
 *
 * D22, verbatim: "compiled into the query" and "checked on the result" are the
 * same sentence in English and different products in practice. A permission
 * check that runs on a fetched page gives a correct page of wrong data — the
 * total is wrong, the facet counts are wrong, and page three is missing rows
 * page two should have shown.
 *
 * So what these tests assert is the PREDICATE, not a filtered result. A test
 * that counted rows would pass just as well against a post-filter, which is
 * exactly the product this change exists to not be.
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

use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\RbacPermissionAsk;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacResolvers;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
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
 * Pins the deny term the raw-SQL emitter produces.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacPermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacMatchSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacPermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\DenyRowSql::class)]
class MagicRbacHandlerDenyTest extends TestCase {

	/**
	 * The shared match evaluator, for the row-level PHP path.
	 *
	 * @var ConditionMatcher
	 */
	private ConditionMatcher $conditionMatcher;

	/**
	 * Build a handler for one caller and their groups.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 * @param string[]    $groups The caller's group IDs.
	 *
	 * @return MagicRbacHandler The handler under test.
	 */
	private function handlerFor(?string $userId, array $groups): MagicRbacHandler {
		return $this->handlerInMode(userId: $userId, groups: $groups, mode: DenyEnforcementMode::MODE_ENFORCING);
	}//end handlerFor()

	/**
	 * A handler for one caller, in one deny enforcement mode.
	 *
	 * Every case above passes `enforcing` through {@see handlerFor()}, because
	 * they are testing what a deny DOES and the instance default is `staging`
	 * (D15). The staging cases call this directly.
	 *
	 * @param string|null $userId The caller, or null for anonymous.
	 * @param string[]    $groups The caller's group IDs.
	 * @param string      $mode   One of DenyEnforcementMode::MODES.
	 *
	 * @return MagicRbacHandler The handler under test.
	 */
	private function handlerInMode(?string $userId, array $groups, string $mode): MagicRbacHandler {
		$userSession = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);

		if ($userId === null) {
			$userSession->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$userSession->method('getUser')->willReturn($user);
			$groupManager->method('getUserGroupIds')->willReturn($groups);
			// Nextcloud's own administrator check, as it answers inside allowed_admin_ranges.
			$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
		}

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $userSession,
				groupManager: $groupManager,
				userManager: $this->createMock(IUserManager::class)
			),
			settings: new MagicRbacSettings(
				appConfig: $this->createMock(IAppConfig::class),
				denyEnforcementMode: $this->modeFixedAt($mode)
			),
			support: new MagicRbacSupport(
				conditionMatcher: $this->conditionMatcher,
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger()
			),
			resolvers: new RbacResolvers(
				objectScopeResolver: null,
				objectGrantResolver: null,
				denyResolver: new DenyResolver(new DenyEntryMatcher())
			)
		);
	}//end handlerInMode()

	/**
	 * A deny enforcement switch pinned to one mode.
	 *
	 * @param string $mode One of DenyEnforcementMode::MODES.
	 *
	 * @return DenyEnforcementMode The pinned switch.
	 */
	private function modeFixedAt(string $mode): DenyEnforcementMode {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($mode);

		return new DenyEnforcementMode($appConfig, new NullLogger());
	}//end modeFixedAt()

	/**
	 * A schema carrying one authorization block.
	 *
	 * @param array|null $authorization The block.
	 *
	 * @return Schema The schema.
	 */
	private function schemaWith(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Zaak');
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schemaWith()

	/**
	 * A stored row carrying the facts of one check.
	 *
	 * @param string     $owner         The row owner.
	 * @param array      $data          The row's object data.
	 * @param array|null $authorization The row's own `_authorization`.
	 * @param string     $uuid          The row's uuid.
	 *
	 * @return ObjectEntity The row.
	 */
	private function row(string $owner, array $data, ?array $authorization, string $uuid): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setOwner($owner);
		$row->setObject($data);
		$row->setAuthorization($authorization);

		return $row;
	}//end row()

	/**
	 * Reset the shared match evaluator before every case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->conditionMatcher = $this->createMock(ConditionMatcher::class);
	}//end setUp()

	/**
	 * The baseline: an ordinary grant emits conditions and does not bypass.
	 *
	 * @return void
	 */
	public function testTheGrantEmitsConditionsBeforeAnyDenyIsWritten(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars']])))->forAction('read'));

		$this->assertFalse($result['bypass']);
		$this->assertNotEmpty($result['conditions']);
	}//end testTheGrantEmitsConditionsBeforeAnyDenyIsWritten()

	/**
	 * 🔴 THE LEAST-PRIVILEGE PROBE, on the query rather than the result.
	 *
	 * A caller denied the action outright gets NO conditions at all, which the
	 * emitter's contract reads as deny-all: the query returns nothing, so the
	 * page is empty, the total is zero and every facet count is zero. Nothing
	 * is fetched and then filtered.
	 *
	 * The control is the line below it: the same caller, the same schema,
	 * without the deny, gets conditions. Without that line an emitter that
	 * returned nothing for everybody would pass.
	 *
	 * @return void
	 */
	public function testADeniedCallerGetsNoConditionsAndTheControlStillDoes(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);

		$denied = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars'], 'deny' => ['read' => ['behandelaars']]])))->forAction('read'));
		$this->assertSame([], $denied['conditions']);
		$this->assertFalse($denied['bypass']);

		$control = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars']])))->forAction('read'));
		$this->assertNotEmpty($control['conditions']);
	}//end testADeniedCallerGetsNoConditionsAndTheControlStillDoes()

	/**
	 * 🔴 Every emitted condition carries the row-level deny term.
	 *
	 * The emitter's caller ORs what it is given. A term that has to hold for
	 * every row therefore has to be AND-ed into each condition — appended
	 * beside them, it would INVERT: a denied row would be admitted by the very
	 * term meant to exclude it. The owner condition is the one that matters
	 * most here, because an object-level deny is usually written about a row
	 * somebody owns.
	 *
	 * @return void
	 */
	public function testEveryConditionCarriesTheRowDenyTermIncludingTheOwnerOne(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars']])))->forAction('read'));

		$this->assertNotEmpty($result['conditions']);
		foreach ($result['conditions'] as $condition) {
			$this->assertStringContainsString('$.deny.read', $condition, 'A condition reached the OR without the deny term.');
		}

		$ownerConditions = array_filter(
			$result['conditions'],
			static fn (string $condition): bool => str_contains($condition, '_owner')
		);
		$this->assertNotEmpty($ownerConditions, 'The owner condition disappeared; the fixture no longer tests what it claims.');
	}//end testEveryConditionCarriesTheRowDenyTermIncludingTheOwnerOne()

	/**
	 * The term names the caller's principals, so it can only deny THEM.
	 *
	 * @return void
	 */
	public function testTheTermNamesTheCallersOwnPrincipals(): void {
		$handler = $this->handlerFor('ana', ['behandelaars', 'waarnemers']);
		$condition = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars']])))->forAction('read'))['conditions'][0];

		$this->assertStringContainsString('"behandelaars"', $condition);
		$this->assertStringContainsString('"waarnemers"', $condition);
		$this->assertStringContainsString('"user:ana"', $condition);
		$this->assertStringContainsString('"public"', $condition);
	}//end testTheTermNamesTheCallersOwnPrincipals()

	/**
	 * The term is scoped to the action being filtered.
	 *
	 * @return void
	 */
	public function testTheTermIsScopedToTheActionBeingFiltered(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$condition = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['update' => ['behandelaars']])))->forAction('update'))['conditions'][0];

		$this->assertStringContainsString('$.deny.update', $condition);
		$this->assertStringNotContainsString('$.deny.read', $condition);
	}//end testTheTermIsScopedToTheActionBeingFiltered()

	/**
	 * A schema with no block at all still carries the term.
	 *
	 * A deny may be written on an OBJECT, so the schemas that configure nothing
	 * — and are therefore watched least — are exactly the ones a skipped term
	 * would leak on. This is the same reasoning that puts the private-scope
	 * predicate on every list query.
	 *
	 * @return void
	 */
	public function testASchemaWithNoBlockStillCarriesTheTerm(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(null)))->forAction('read'));

		$this->assertNotEmpty($result['conditions']);
		foreach ($result['conditions'] as $condition) {
			$this->assertStringContainsString('$.deny.read', $condition);
		}
	}//end testASchemaWithNoBlockStillCarriesTheTerm()

	/**
	 * An administrator still bypasses everything, deny included.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md#scenario-admin-bypasses-vertrouwelijkheidaanduiding-filtering
	 *
	 * @return void
	 */
	public function testAnAdministratorStillBypasses(): void {
		$handler = $this->handlerFor('root', ['admin']);
		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['admin'], 'deny' => ['read' => ['admin']]])))->forAction('read'));

		$this->assertTrue($result['bypass']);
	}//end testAnAdministratorStillBypasses()

	/**
	 * 🔴 The list and the per-object read agree on the same object.
	 *
	 * A denied row that still appeared in a list is the worst of both answers:
	 * the caller sees the row, learns the identifier, and is refused on the
	 * read. This asserts the two halves of that sentence in one case.
	 *
	 * @return void
	 */
	public function testTheListAndTheObjectReadAgreeOnADeniedRow(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith(['read' => ['behandelaars']]);

		// The object read refuses the denied row.
		$this->assertFalse(
			$handler->hasRowPermission(
				ask: new RbacPermissionAsk(schema: $schema, action: 'read'),
				row: $this->row('ana', ['title' => 'geheim'], ['deny' => ['read' => ['behandelaars']]], 'aaaaaaaa-0000-0000-0000-000000000001')
			)
		);

		// And the same caller reads an undenied row of the same schema, so the
		// refusal above is about the deny and not about the caller.
		$this->assertTrue(
			$handler->hasRowPermission(
				ask: new RbacPermissionAsk(schema: $schema, action: 'read'),
				row: $this->row('ana', ['title' => 'gewoon'], null, 'aaaaaaaa-0000-0000-0000-000000000002')
			)
		);

		// And the list carries a term that can exclude exactly that row.
		$condition = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $schema))->forAction('read'))['conditions'][0];
		$this->assertStringContainsString('$.deny.read', $condition);
		$this->assertStringContainsString('"behandelaars"', $condition);
	}//end testTheListAndTheObjectReadAgreeOnADeniedRow()

	/**
	 * A deny on the row beats the owner bypass on the object path too.
	 *
	 * @return void
	 */
	public function testTheRowDenyBeatsTheOwnerBypassOnTheObjectPath(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);

		$this->assertFalse(
			$handler->hasRowPermission(
				ask: new RbacPermissionAsk(schema: $this->schemaWith(['delete' => ['behandelaars']]), action: 'delete'),
				row: $this->row('ana', ['title' => 'van mij'], ['deny' => ['delete' => ['user:ana']]], 'aaaaaaaa-0000-0000-0000-000000000003')
			)
		);
	}//end testTheRowDenyBeatsTheOwnerBypassOnTheObjectPath()

	/**
	 * A conditional deny this emitter cannot compile denies the whole list.
	 *
	 * Over-denying is visible the moment somebody looks for a row. The other
	 * direction leaks, and is not.
	 *
	 * @return void
	 */
	public function testAnUncompilableConditionalDenyDeniesTheWholeList(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(
				[
					'read' => ['behandelaars'],
					'deny' => ['read' => [['group' => 'behandelaars', 'match' => []]]],
				]
			)))->forAction('read'));

		$this->assertSame([], $result['conditions']);
	}//end testAnUncompilableConditionalDenyDeniesTheWholeList()

	/**
	 * 🔴 A staged deny never reaches the WHERE clause.
	 *
	 * The deny does not ship enforcing (D15), and a staged deny that still
	 * removed rows from a list would be enforcement wearing a different label.
	 * The list is also where it would show first and hurt most: the total and
	 * every facet count are computed over the predicate, so a staged deny in the
	 * query moves numbers on a dashboard nobody warned anybody about.
	 *
	 * @return void
	 */
	public function testAStagedDenyEmitsNoPredicateAndKeepsTheRowsInTheList(): void {
		$handler = $this->handlerInMode('ana', ['behandelaars'], DenyEnforcementMode::MODE_STAGING);

		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars'], 'deny' => ['read' => ['behandelaars']]])))->forAction('read'));

		// Enforcing, this exact fixture yields no conditions at all
		// ({@see testADeniedCallerGetsNoConditionsAndTheControlStillDoes()}).
		$this->assertNotEmpty($result['conditions']);
		foreach ($result['conditions'] as $condition) {
			$this->assertStringNotContainsString(
				'$.deny.read',
				$condition,
				'A staged deny reached the WHERE clause; the total and the facet counts would already have moved.'
			);
		}
	}//end testAStagedDenyEmitsNoPredicateAndKeepsTheRowsInTheList()

	/**
	 * `off` also emits no predicate, by the same switch.
	 *
	 * @return void
	 */
	public function testTheOffModeEmitsNoDenyPredicateEither(): void {
		$handler = $this->handlerInMode('ana', ['behandelaars'], DenyEnforcementMode::MODE_OFF);

		$result = $handler->buildRbacConditionsSql((new RbacAccessCall(schema: $this->schemaWith(['read' => ['behandelaars'], 'deny' => ['read' => ['behandelaars']]])))->forAction('read'));

		$this->assertNotEmpty($result['conditions']);
		foreach ($result['conditions'] as $condition) {
			$this->assertStringNotContainsString('$.deny.read', $condition);
		}
	}//end testTheOffModeEmitsNoDenyPredicateEither()

	/**
	 * The object path stages too, so the four enforcement paths agree.
	 *
	 * A path that kept enforcing while the others staged is exactly the drift
	 * the single switch exists to prevent, and it is invisible from any one of
	 * them.
	 *
	 * @return void
	 */
	public function testTheObjectPathAlsoStagesRatherThanRefusing(): void {
		$handler = $this->handlerInMode('ana', ['behandelaars'], DenyEnforcementMode::MODE_STAGING);
		$schema = $this->schemaWith(['read' => ['behandelaars']]);

		$this->assertTrue(
			$handler->hasRowPermission(
				ask: new RbacPermissionAsk(schema: $schema, action: 'read'),
				row: $this->row('ana', ['title' => 'geheim'], ['deny' => ['read' => ['behandelaars']]], 'bbbbbbbb-0000-0000-0000-000000000001')
			)
		);
	}//end testTheObjectPathAlsoStagesRatherThanRefusing()

	/**
	 * The same call enforcing, as the control that separates staging from a
	 * fixture that never denied anything.
	 *
	 * @return void
	 */
	public function testTheSameObjectCallRefusesWhenEnforcing(): void {
		$handler = $this->handlerInMode('ana', ['behandelaars'], DenyEnforcementMode::MODE_ENFORCING);
		$schema = $this->schemaWith(['read' => ['behandelaars']]);

		$this->assertFalse(
			$handler->hasRowPermission(
				ask: new RbacPermissionAsk(schema: $schema, action: 'read'),
				row: $this->row('ana', ['title' => 'geheim'], ['deny' => ['read' => ['behandelaars']]], 'bbbbbbbb-0000-0000-0000-000000000002')
			)
		);
	}//end testTheSameObjectCallRefusesWhenEnforcing()

	/**
	 * The entity the row predicate is written against still has the column.
	 *
	 * A guard against the quiet version of this going wrong: the term reads
	 * `_authorization`, and a rename of that column would leave the predicate
	 * syntactically fine and semantically empty.
	 *
	 * @return void
	 */
	public function testTheObjectEntityStillCarriesTheAuthorizationColumn(): void {
		$object = new ObjectEntity();
		$object->setAuthorization(['deny' => ['read' => ['behandelaars']]]);

		$this->assertSame(['deny' => ['read' => ['behandelaars']]], $object->getAuthorization());
	}//end testTheObjectEntityStillCarriesTheAuthorizationColumn()
}//end class
