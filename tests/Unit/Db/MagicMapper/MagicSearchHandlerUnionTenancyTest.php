<?php

/**
 * OpenRegister - the organisation boundary on the string-built query paths.
 *
 * The UNION search arms and the UNION facet arms build their WHERE clause as
 * text rather than through the QueryBuilder, so they cannot reuse
 * `applyOrganizationFilter()`. For a long time that meant they simply did not
 * carry the boundary at all: the RBAC half was ported across, the organisation
 * half was not, and a cross-table read returned rows from other organisations
 * while every other path denied them.
 *
 * These tests pin the rendering of each decision the organisation handler can
 * take, including the two that mean "no rows" and the one that means "every
 * row", so that a renderer which always emitted something, or never did, cannot
 * pass.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/private-object-scope/spec.md#requirement-the-private-principal-is-honoured-identically-on-every-enforcement-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PreservedListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PreservedListing::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeletedLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\DraftListRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\LifecycleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\WhereClauseRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationlessAdmission::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ArchivedLens::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TmloFilterSql::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\EnabledAnnotation::class)]
final class MagicSearchHandlerUnionTenancyTest extends TestCase {

	/**
	 * Build a handler whose organisation and RBAC decisions are dictated.
	 *
	 * Both doubles use `onlyMethods` semantics by construction — they are
	 * `createMock()` of the real classes, so a method the real class does not
	 * declare cannot be stubbed and a renamed collaborator method fails here
	 * rather than silently passing.
	 *
	 * @param array<string, mixed> $scope             The organisation decision to render.
	 * @param bool                 $conditionalBypass Whether RBAC rules would bypass tenancy.
	 * @param bool                 $holdsGrants       Whether the caller holds per-object grants.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(
		array $scope,
		bool $conditionalBypass = false,
		bool $holdsGrants = false,
		bool $admitsOrganisationless = false,
	): MagicSearchHandler {
		$connection = $this->createMock(IDBConnection::class);
		// Quoting is the database's job; here it only has to be visible, so the
		// assertions can read the uuid that reached the SQL rather than the one
		// the test handed in.
		$connection->method('quote')->willReturnCallback(
			static fn ($value): string => "'" . (string)$value . "'"
		);

		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('getConnection')->willReturn($connection);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacConditionsSql')->willReturn(['bypass' => true, 'conditions' => []]);
		$rbac->method('hasConditionalRulesBypassingMultitenancy')->willReturn($conditionalBypass);
		$rbac->method('currentCallerHoldsObjectGrants')->willReturn($holdsGrants);
		$rbac->method('publicReadLiftsOrganisationFilter')->willReturn(true);
		$rbac->method('admitsOrganisationlessRowsThroughCascade')->willReturn($admitsOrganisationless);

		$organisation = $this->createMock(MagicOrganizationHandler::class);
		$organisation->method('resolveOrganizationScope')->willReturn($scope);
		$organisation->method('isAdminOverrideEnabled')->willReturn(false);

		return new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $this->createMock(LoggerInterface::class),
				schemaTypeConverter: $this->createMock(SchemaTypeConverter::class),
				dateTimeNormalizer: $this->createMock(DateTimeNormalizer::class)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $rbac,
				organizationHandler: $organisation,
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);
	}//end handler()

	/**
	 * The conditions a query produces, joined for substring assertions.
	 *
	 * @param MagicSearchHandler   $handler The handler under test.
	 * @param array<string, mixed> $query   The query.
	 *
	 * @return string The conditions, joined with AND as the arm would join them.
	 */
	private function sqlFor(MagicSearchHandler $handler, array $query = []): string {
		return implode(
			' AND ',
			$handler->buildWhereClause(request: new WhereClauseRequest(query: $query, table: new MagicReadTable(schema: new Schema())))
		);
	}//end sqlFor()

	/**
	 * The ordinary case: a member of one organisation is confined to it.
	 *
	 * @return void
	 */
	public function testTheUnionArmIsConfinedToTheCallersOrganisation(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']])
		);

		$this->assertStringContainsString("_organisation IN ('org-a')", $sql);
	}//end testTheUnionArmIsConfinedToTheCallersOrganisation()

	/**
	 * Several organisations, and the shared master data holders folded in with
	 * them, all reach the SQL.
	 *
	 * @return void
	 */
	public function testEveryReadableOrganisationReachesTheSql(): void {
		$sql = $this->sqlFor(
			$this->handler(
				['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a', 'org-parent', 'holder']]
			)
		);

		$this->assertStringContainsString("_organisation IN ('org-a', 'org-parent', 'holder')", $sql);
	}//end testEveryReadableOrganisationReachesTheSql()

	/**
	 * An admin also sees the rows that belong to no organisation.
	 *
	 * ⚠️ This is the exact defect the aggregation API shipped: `IN` never
	 * matches NULL, so rendering only the `IN` half made every org-less row
	 * invisible while the list path returned it. The disjunct is the test.
	 *
	 * @return void
	 */
	public function testTheOrgLessRowsGetTheirOwnDisjunct(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_IN_OR_NULL, 'uuids' => ['org-a']])
		);

		$this->assertStringContainsString(
			"(_organisation IN ('org-a') OR _organisation IS NULL)",
			$sql
		);
	}//end testTheOrgLessRowsGetTheirOwnDisjunct()

	/**
	 * An admin with no active organisation sees only the org-less rows.
	 *
	 * @return void
	 */
	public function testNullOnlyRendersTheNullPredicate(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_NULL_ONLY, 'uuids' => []])
		);

		$this->assertStringContainsString('_organisation IS NULL', $sql);
		$this->assertStringNotContainsString('IN (', $sql);
	}//end testNullOnlyRendersTheNullPredicate()

	/**
	 * The least privileged principal that should be refused: an authenticated
	 * user with no active organisation at all.
	 *
	 * @return void
	 */
	public function testAUserWithNoOrganisationIsRefused(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_NONE, 'uuids' => []])
		);

		$this->assertStringContainsString('1 = 0', $sql);
	}//end testAUserWithNoOrganisationIsRefused()

	/**
	 * "In these organisations", with no organisation named, is the empty set.
	 *
	 * Without this the `IN ()` would be either a syntax error or, worse on some
	 * platforms, a clause that matches nothing silently while the reader
	 * believes a boundary was applied.
	 *
	 * @return void
	 */
	public function testAScopedDecisionWithNoUuidsIsRefused(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => []])
		);

		$this->assertStringContainsString('1 = 0', $sql);
		$this->assertStringNotContainsString('IN ()', $sql);
	}//end testAScopedDecisionWithNoUuidsIsRefused()

	/**
	 * A decision this renderer cannot read denies everything.
	 *
	 * The aggregation renderer answers an unknown mode by refusing and falling
	 * back to the PHP path. A UNION arm has nothing to fall back to, so the only
	 * safe answer here is no rows — never "no condition", which is how a missing
	 * boundary reads in SQL.
	 *
	 * @return void
	 */
	public function testAnUnreadableDecisionFailsClosed(): void {
		$sql = $this->sqlFor($this->handler(['mode' => 'a-mode-from-a-later-version', 'uuids' => ['org-a']]));

		$this->assertStringContainsString('1 = 0', $sql);
		$this->assertStringNotContainsString("'org-a'", $sql);
	}//end testAnUnreadableDecisionFailsClosed()

	/**
	 * CONTROL: a caller who may see everything gets no organisation condition.
	 *
	 * Without this, a renderer that emitted `1 = 0` for every decision would
	 * pass half the tests above, and one that emitted an `IN` for every decision
	 * would pass the other half.
	 *
	 * @return void
	 */
	public function testAnUnboundedScopeEmitsNoOrganisationCondition(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []])
		);

		$this->assertStringNotContainsString('_organisation', $sql);
		$this->assertStringNotContainsString('1 = 0', $sql);
	}//end testAnUnboundedScopeEmitsNoOrganisationCondition()

	/**
	 * A per-object grant does not widen the tenant edge.
	 *
	 * A grant holder keeps the boundary even on a schema whose conditional rules
	 * would otherwise skip it (design D3c). This is the whole reason the union
	 * path mattered: the grant predicate was already there, so a grant was the
	 * one way a row from another organisation could be reached.
	 *
	 * @return void
	 */
	public function testAGrantHolderKeepsTheBoundary(): void {
		$sql = $this->sqlFor(
			$this->handler(
				['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']],
				conditionalBypass: true,
				holdsGrants: true
			)
		);

		$this->assertStringContainsString("_organisation IN ('org-a')", $sql);
	}//end testAGrantHolderKeepsTheBoundary()

	/**
	 * CONTROL for the test above: without a grant, a conditional rule still
	 * bypasses tenancy here exactly as it does on the QueryBuilder path.
	 *
	 * This asserts PARITY, not a policy: the point of the change is that both
	 * paths take one decision, so a new rule invented only for the union arms
	 * would be its own kind of divergence.
	 *
	 * @return void
	 */
	public function testAConditionalRuleBypassesTenancyJustAsItDoesOnTheQueryBuilderPath(): void {
		$sql = $this->sqlFor(
			$this->handler(
				['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']],
				conditionalBypass: true,
				holdsGrants: false
			)
		);

		$this->assertStringNotContainsString('_organisation', $sql);
	}//end testAConditionalRuleBypassesTenancyJustAsItDoesOnTheQueryBuilderPath()

	/**
	 * An explicit `_multitenancy=false` is honoured, including as a string.
	 *
	 * Query-string parameters arrive as text, and `"false"` is a non-empty
	 * string: read by identity it would have meant true, and read by truthiness
	 * it would have meant true as well.
	 *
	 * @param mixed $value A spelling of false that arrives over the wire.
	 *
	 * @return void
	 */
	#[DataProvider('falseSpellings')]
	public function testAnExplicitOptOutDropsTheBoundary(mixed $value): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']]),
			['_multitenancy' => $value]
		);

		$this->assertStringNotContainsString('_organisation', $sql);
	}//end testAnExplicitOptOutDropsTheBoundary()

	/**
	 * The spellings of false a query string actually produces.
	 *
	 * @return array<string, array{0: mixed}> The cases.
	 */
	public static function falseSpellings(): array {
		return [
			'the string' => ['false'],
			'the boolean' => [false],
			'the digit' => ['0'],
		];
	}//end falseSpellings()

	/**
	 * A flag that means neither leaves the boundary on.
	 *
	 * The only thing this flag can do is turn access control OFF, so an
	 * unreadable request is not permission to skip it.
	 *
	 * @return void
	 */
	public function testAnUnreadableFlagKeepsTheBoundary(): void {
		$sql = $this->sqlFor(
			$this->handler(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']]),
			['_multitenancy' => ['not', 'a', 'flag']]
		);

		$this->assertStringContainsString("_organisation IN ('org-a')", $sql);
	}//end testAnUnreadableFlagKeepsTheBoundary()

	/**
	 * A related-row subquery gets the SAME organisation scope the list applies to that table.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryIsConfinedToTheCallersOrganisation(): void {
		$scope = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');

		$decided = $method->invoke($this->handler($scope), [], new MagicReadTable(schema: new Schema(), registerId: 1));

		$this->assertSame($scope, $decided);
	}//end testARelatedRowSubqueryIsConfinedToTheCallersOrganisation()

	/**
	 * Where the list waives the boundary (an RBAC rule governs), the subquery waives it too, and a grant holder keeps it.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryWaivesTheBoundaryExactlyWhereTheListDoes(): void {
		$scope  = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');

		$waived = $method->invoke($this->handler($scope, conditionalBypass: true), [], new MagicReadTable(schema: new Schema(), registerId: 1));
		$this->assertSame(MagicOrganizationHandler::SCOPE_ALL, $waived['mode']);

		$held = $method->invoke($this->handler($scope, conditionalBypass: true, holdsGrants: true), [], new MagicReadTable(schema: new Schema(), registerId: 1));
		$this->assertSame($scope, $held);
	}//end testARelatedRowSubqueryWaivesTheBoundaryExactlyWhereTheListDoes()
	/**
	 * 🔴 THE UNION BUILDER REFUSES `_related` AND `_referenced` INSTEAD OF DROPPING THEM.
	 *
	 * Underscore keys are skipped there, so a cross-table search carrying one
	 * answered the unfiltered set. The single-table path refuses with the same
	 * exception type.
	 *
	 * @return void
	 */
	public function testTheUnionBuilderRefusesRelatedRowFilters(): void {
		$handler = $this->handler(['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []]);

		foreach (['_related', '_referenced'] as $key) {
			try {
				$handler->buildWhereClause(request: new WhereClauseRequest(query: [$key => ['caseProperty' => ['case' => ['value' => 'x']]]], table: new MagicReadTable(schema: new Schema())));
				$this->fail('Expected a refusal for ' . $key);
			} catch (\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException $e) {
				$this->assertStringContainsString("'" . $key . "'", $e->getMessage());
			}
		}

		// The control: without the keys the same builder answers.
		$this->assertIsArray($handler->buildWhereClause(request: new WhereClauseRequest(query: [], table: new MagicReadTable(schema: new Schema()))));
	}//end testTheUnionBuilderRefusesRelatedRowFilters()

	/**
	 * Where the list admits organisation-less rows through a cascade rule, the
	 * related subquery admits them too; an explicit multitenancy request does not.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryAdmitsOrganisationlessRowsWhereTheListDoes(): void {
		$scope  = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');
		$table  = new MagicReadTable(schema: new Schema(), registerId: 1);

		$admitted = $method->invoke($this->handler($scope, admitsOrganisationless: true), [], $table);
		$this->assertSame(['mode' => MagicOrganizationHandler::SCOPE_IN_OR_NULL, 'uuids' => ['org-a']], $admitted);

		$explicit = $method->invoke($this->handler($scope, admitsOrganisationless: true), ['_multitenancy_explicit' => true], $table);
		$this->assertSame($scope, $explicit);
	}//end testARelatedRowSubqueryAdmitsOrganisationlessRowsWhereTheListDoes()

	/**
	 * `_multitenancy=false` waives the boundary for the related subquery as it does for the list.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryHonoursTheMultitenancyOptOut(): void {
		$scope  = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');

		$off = $method->invoke($this->handler($scope), ['_multitenancy' => false], new MagicReadTable(schema: new Schema(), registerId: 1));
		$this->assertSame(MagicOrganizationHandler::SCOPE_ALL, $off['mode']);

		// A string 'false' from the query string is read as false too; an unreadable value keeps the boundary ON.
		$string = $method->invoke($this->handler($scope), ['_multitenancy' => 'false'], new MagicReadTable(schema: new Schema(), registerId: 1));
		$this->assertSame(MagicOrganizationHandler::SCOPE_ALL, $string['mode']);
		$garbage = $method->invoke($this->handler($scope), ['_multitenancy' => ['x']], new MagicReadTable(schema: new Schema(), registerId: 1));
		$this->assertSame($scope, $garbage);
	}//end testARelatedRowSubqueryHonoursTheMultitenancyOptOut()

	/**
	 * `_rbac=false` does not widen the tenant edge: no RBAC rule can waive the boundary, so it stands.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryKeepsTheBoundaryWhenRbacIsOff(): void {
		$scope  = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');

		// Even a handler that WOULD waive the boundary for an RBAC caller must not do so with RBAC off.
		$decided = $method->invoke($this->handler($scope, conditionalBypass: true), ['_rbac' => false], new MagicReadTable(schema: new Schema(), registerId: 1));

		$this->assertSame($scope, $decided);
	}//end testARelatedRowSubqueryKeepsTheBoundaryWhenRbacIsOff()

	/**
	 * An anonymous caller (no active organisation) gets the empty scope, which the subquery renders as no rows.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryGivesAnAnonymousCallerNoRows(): void {
		$none   = ['mode' => MagicOrganizationHandler::SCOPE_NONE, 'uuids' => []];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');

		$decided = $method->invoke($this->handler($none), [], new MagicReadTable(schema: new Schema(), registerId: 1));

		$this->assertSame($none, $decided);
	}//end testARelatedRowSubqueryGivesAnAnonymousCallerNoRows()

	/**
	 * A public schema drops the boundary unless the caller explicitly asked for multitenancy.
	 *
	 * @return void
	 */
	public function testARelatedRowSubqueryOfAPublicSchemaDropsTheBoundaryUnlessExplicit(): void {
		$scope  = ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
		$method = new \ReflectionMethod(MagicSearchHandler::class, 'organisationScopeForRelated');
		$public = new Schema();
		$public->setAuthorization(['read' => ['public']]);

		$dropped = $method->invoke($this->handler($scope), [], new MagicReadTable(schema: $public, registerId: 1));
		$this->assertSame(MagicOrganizationHandler::SCOPE_ALL, $dropped['mode']);

		$explicit = $method->invoke($this->handler($scope), ['_multitenancy_explicit' => true], new MagicReadTable(schema: $public, registerId: 1));
		$this->assertSame($scope, $explicit);
	}//end testARelatedRowSubqueryOfAPublicSchemaDropsTheBoundaryUnlessExplicit()
}//end class
