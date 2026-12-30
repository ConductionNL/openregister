<?php

/**
 * The caller that turns a `_related` block into SQL on a real query.
 *
 * 🔴 THE POINT OF THIS CLASS IS THAT IT REFUSES. A `_related` block that is
 * dropped answers the UNFILTERED set to a deliberately narrow question, and the
 * response looks identical to a correctly filtered one. The parser already
 * throws on a malformed block; these are the two refusals only a live lookup
 * can make.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * `RelatedRowQueryApplier`.
 */
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowInnerRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\AliasedRows::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowApplyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBlockField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBoundCondition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubquery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowColumnSql::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNarrowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
class RelatedRowQueryApplierTest extends TestCase {

	/**
	 * Build an applier whose schema lookup returns the given rows.
	 *
	 * @param array<int, Schema> $found       What findBySlug returns.
	 * @param bool               $tableExists Whether the related schema's table exists.
	 * @param PropertyReadGuard|null $guard   The property read guard, when the test needs to decide it.
	 *
	 * @return RelatedRowQueryApplier The applier.
	 */
	private function applierFinding(array $found, bool $tableExists=true, ?PropertyReadGuard $guard=null): RelatedRowQueryApplier {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findBySlug')->willReturn($found);

		$tableHandler = $this->createMock(MagicTableHandler::class);
		$tableHandler->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');
		$tableHandler->method('existsTableForRegisterSchema')->willReturn($tableExists);

		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacPredicateForAlias')->willReturn('rel0._owner = \'alice\'');

		return new RelatedRowQueryApplier(
			lookups: new RelatedRowLookups(schemaMapper: $schemaMapper, tableHandler: $tableHandler),
			db: $this->createMock(IDBConnection::class),
			logger: new NullLogger(),
			access: new RelatedRowAccess(rbac: $rbac, logger: new NullLogger(), guard: $guard)
		);
	}//end applierFinding()

	/**
	 * An organisation scope that admits every organisation (admin bypass, system context).
	 *
	 * @return callable The scope resolver.
	 */
	private function allOrganisations(): callable {
		return static fn (): array => ['mode' => MagicOrganizationHandler::SCOPE_ALL, 'uuids' => []];
	}//end allOrganisations()

	/**
	 * A schema.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setProperties(['case' => ['type' => 'string'], 'value' => ['type' => 'number']]);

		return $schema;
	}//end schema()

	/**
	 * A register.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(1);

		return $register;
	}//end register()

	/**
	 * A query carrying one related block.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function relatedQuery(): array {
		return [
			'_related' => [
				'caseProperty' => [
					'case' => ['value' => ['gte' => '100']],
				],
			],
		];
	}//end relatedQuery()

	/**
	 * 🔑 NO `_related` KEY MEANS NO WORK AND NO CHANGE.
	 *
	 * Every existing call site goes through here, so the quiet path has to stay
	 * quiet: nothing looked up, nothing added to the query.
	 *
	 * @return void
	 */
	public function testAQueryWithoutRelatedBlocksIsUntouched(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		$applied = $this->applierFinding([])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: ['_limit' => 10]);

		$this->assertSame(0, $applied);
	}//end testAQueryWithoutRelatedBlocksIsUntouched()

	/**
	 * 🔴 A SCHEMA NOBODY CAN NAME ENDS THE QUERY.
	 *
	 * Skipping the block would answer every case in the register, presented as
	 * the answer to a narrow question, with nothing in the response to say the
	 * filter was never applied.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaIsRefusedNotSkipped(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		$this->expectException(InvalidArgumentException::class);

		$this->applierFinding([])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: $this->relatedQuery());
	}//end testAnUnresolvableSchemaIsRefusedNotSkipped()

	/**
	 * Two schemas answering one slug is ambiguous, so it is refused.
	 *
	 * Picking the first would silently filter against whichever happened to be
	 * created first, and be right often enough to go unnoticed.
	 *
	 * @return void
	 */
	public function testAnAmbiguousSchemaNameIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->applierFinding([$this->schema(), $this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $this->createMock(IQueryBuilder::class), register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: $this->relatedQuery());
	}//end testAnAmbiguousSchemaNameIsRefused()

	/**
	 * An unresolvable schema is the refusal the API answers with HTTP 400, as a bad `_ref` block is.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaIsTheRefusalTheApiAnswersWith400(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);

		$this->applierFinding(found: [])->apply(
			target: new RelatedRowFilterTarget(
				qb: $this->createMock(IQueryBuilder::class),
				register: $this->register(),
				organisationScopeFor: $this->allOrganisations()
			),
			query: $this->relatedQuery()
		);
	}//end testAnUnresolvableSchemaIsTheRefusalTheApiAnswersWith400()

	/**
	 * A malformed `_related` block is the refusal the API answers with HTTP 400, never a 500.
	 *
	 * @return void
	 */
	public function testAMalformedRelatedBlockIsTheRefusalTheApiAnswersWith400(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		$this->expectException(RelatedRowFilterNotSupportedException::class);

		$this->applierFinding(found: [$this->schema()])->apply(
			target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()),
			query: ['_related' => 'x']
		);
	}//end testAMalformedRelatedBlockIsTheRefusalTheApiAnswersWith400()

	/**
	 * A resolvable block narrows the query and binds its parameters.
	 *
	 * The control for the two refusals above: without it, "0 clauses applied"
	 * could equally mean the applier never works.
	 *
	 * @return void
	 */
	public function testAResolvableBlockNarrowsTheQuery(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->once())->method('andWhere');
		$qb->expects($this->atLeastOnce())->method('setParameter');
		$qb->method('createFunction')->willReturnArgument(0);

		$applied = $this->applierFinding([$this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: $this->relatedQuery());

		$this->assertSame(1, $applied);
	}//end testAResolvableBlockNarrowsTheQuery()

	/**
	 * 🔴 A REGISTER NAMED IN THE QUERY IS ENOUGH, BECAUSE THE FACET PATH PASSES
	 * NO REGISTER ID AT ALL.
	 *
	 * `MagicFacetHandler` calls `buildFilteredQuery()` without one. The first
	 * wiring read only the explicit argument, so a facet request carrying
	 * `_related` was refused even when the query itself named the register, and
	 * the alternative failure is worse than the refusal: a facet count that
	 * ignores a filter the list honours describes every case in the register
	 * beside a narrowed list. Nothing looks broken; the numbers answer a
	 * different question.
	 *
	 * @return void
	 */
	public function testTheRegisterMayComeFromTheQueryItself(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->expects($this->once())->method('andWhere');

		$query = $this->relatedQuery();
		$query['register'] = '1';

		$applied = $this->applierFinding([$this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: $query);

		$this->assertSame(1, $applied);
	}//end testTheRegisterMayComeFromTheQueryItself()

	/**
	 * 🔴 A REFERENCED SCHEMA WITHOUT A TABLE MATCHES NOTHING, IT DOES NOT FAIL.
	 *
	 * A schema that has never stored an object has no magic table. Rendering
	 * the subquery against it answered HTTP 500 (`relation does not exist`).
	 * No row can exist there, so the block narrows to the empty set.
	 *
	 * @return void
	 */
	public function testAReferencedSchemaWithoutATableMatchesNothing(): void {
		$conditions = [];
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->expects($this->never())->method('setParameter');
		$qb->method('andWhere')->willReturnCallback(
			function ($condition) use (&$conditions, $qb) {
				$conditions[] = $condition;
				return $qb;
			}
		);

		$applied = $this->applierFinding(found: [$this->schema()], tableExists: false)->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: [
				'_referenced' => [
					'subsidieAanvraag' => [
						'subsidieaanvraag' => ['case' => '9eab0293-7ce5-4bcf-b7aa-0ab79a1eab4f'],
					],
				],
			]);

		$this->assertSame(1, $applied);
		$this->assertSame(['1 = 0'], $conditions);
	}//end testAReferencedSchemaWithoutATableMatchesNothing()

	/**
	 * 🔴 A CONDITION ON A PROPERTY THE CALLER MAY NOT READ IS REFUSED.
	 *
	 * The related schema's row predicate says which rows may be consulted, not
	 * which of their fields: `gt`/`lt` on a withheld `salary` is a binary search
	 * for its value. The query ends, and nothing is added to it.
	 *
	 * @return void
	 */
	public function testAConditionOnAnUnreadablePropertyIsRefused(): void {
		$guard = $this->createMock(PropertyReadGuard::class);
		$guard->expects($this->atLeastOnce())->method('mayRead')->willReturn(false);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('andWhere');

		$this->expectException(InvalidArgumentException::class);

		$this->applierFinding(found: [$this->schema()], guard: $guard)->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: $this->relatedQuery());
	}//end testAConditionOnAnUnreadablePropertyIsRefused()

	/**
	 * The control: the same block with a readable property is applied.
	 *
	 * @return void
	 */
	public function testAConditionOnAReadablePropertyIsApplied(): void {
		$guard = $this->createMock(PropertyReadGuard::class);
		$guard->method('mayRead')->willReturn(true);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnArgument(0);
		$qb->expects($this->once())->method('andWhere');

		$applied = $this->applierFinding(found: [$this->schema()], guard: $guard)->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: $this->relatedQuery());

		$this->assertSame(1, $applied);
	}//end testAConditionOnAReadablePropertyIsApplied()
	/**
	 * 🔴 THE RELATED ROWS ARE CONFINED TO THE CALLER'S ORGANISATION.
	 *
	 * The row predicate carries no `_organisation` term, so on a schema with no
	 * authorization block a foreign organisation's row satisfied a related-row
	 * condition. The subquery now carries the boundary the list applies.
	 *
	 * @return void
	 */
	public function testTheRelatedRowsAreConfinedToTheCallersOrganisation(): void {
		$sql        = [];
		$parameters = [];
		$qb         = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnCallback(static function (string $text) use (&$sql): string {
			$sql[] = $text;
			return $text;
		});
		$qb->method('setParameter')->willReturnCallback(function (string $name, mixed $value) use (&$parameters, $qb) {
			$parameters[$name] = $value;
			return $qb;
		});

		$this->applierFinding([$this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: static fn (): array => ['mode' => MagicOrganizationHandler::SCOPE_IN_OR_NULL, 'uuids' => ['org-a', 'org-b']]), query: $this->relatedQuery());

		$this->assertStringContainsString("(rel0._owner = 'alice') AND (rel0._organisation IN (:rel0_org0, :rel0_org1) OR rel0._organisation IS NULL)", $sql[0]);
		$this->assertSame('org-a', $parameters['rel0_org0']);
		$this->assertSame('org-b', $parameters['rel0_org1']);
	}//end testTheRelatedRowsAreConfinedToTheCallersOrganisation()

	/**
	 * No organisation, or a scope the renderer does not know, matches nothing; null-only matches the org-less rows.
	 *
	 * @return void
	 */
	public function testAScopeThatAdmitsNothingMatchesNothing(): void {
		$cases = [
			'none'    => [['mode' => MagicOrganizationHandler::SCOPE_NONE, 'uuids' => []], 'AND 1 = 0'],
			'unknown' => [['mode' => 'surprise', 'uuids' => ['org-a']], 'AND 1 = 0'],
			'empty'   => [['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => []], 'AND 1 = 0'],
			'null'    => [['mode' => MagicOrganizationHandler::SCOPE_NULL_ONLY, 'uuids' => []], 'AND rel0._organisation IS NULL'],
		];

		foreach ($cases as $label => [$scope, $expected]) {
			$sql = [];
			$qb  = $this->createMock(IQueryBuilder::class);
			$qb->method('createFunction')->willReturnCallback(static function (string $text) use (&$sql): string {
				$sql[] = $text;
				return $text;
			});

			$this->applierFinding([$this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: static fn (): array => $scope), query: $this->relatedQuery());

			$this->assertStringContainsString($expected, $sql[0], $label);
		}
	}//end testAScopeThatAdmitsNothingMatchesNothing()
	/**
	 * 🔴 A METADATA COLUMN OR AN UNKNOWN NAME IS NOT A PROPERTY OF THE RELATED SCHEMA.
	 *
	 * Without the lookup, `_owner`, `_authorization` and `_status` of readable
	 * rows could be compared with `gt`/`lt` (sharing metadata by binary search),
	 * and an unknown name reached the database as an unknown column.
	 *
	 * @return void
	 */
	public function testAFieldThatIsNotAPropertyOfTheRelatedSchemaIsRefused(): void {
		foreach (['_owner', '_authorization', '_status', 'noSuchProperty'] as $field) {
			$qb = $this->createMock(IQueryBuilder::class);
			$qb->expects($this->never())->method('andWhere');

			try {
				$this->applierFinding([$this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $qb, register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: ['_related' => ['caseProperty' => ['case' => [$field => ['gt' => 'a']]]]]);
				$this->fail('Expected a refusal for ' . $field);
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString("'" . $field . "'", $e->getMessage());
			}
		}
	}//end testAFieldThatIsNotAPropertyOfTheRelatedSchemaIsRefused()

	/**
	 * The foreign key the join compares is a property of the related schema too, for `_related`.
	 *
	 * @return void
	 */
	public function testAForeignKeyThatIsNotAPropertyIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("'_organisation'");

		$this->applierFinding([$this->schema()])->apply(target: new RelatedRowFilterTarget(qb: $this->createMock(IQueryBuilder::class), register: $this->register(), organisationScopeFor: $this->allOrganisations()), query: ['_related' => ['caseProperty' => ['_organisation' => ['value' => 'x']]]]);
	}//end testAForeignKeyThatIsNotAPropertyIsRefused()
}//end class
