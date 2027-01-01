<?php

/**
 * `_ref` blocks run through the related-row applier as forward filters.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\AliasedRows;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A `_ref` block is read against the queried schema and applied as the forward
 * EXISTS clause a `_referenced` block makes, under the referenced schema's own
 * access predicate; a block that cannot be read is refused, never dropped.
 */
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferenceFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowApplyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowInnerRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubquery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\AliasedRows::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBlockField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowBoundCondition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferenceRegister::class)]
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
class ReferenceFilterApplyTest extends TestCase {

	/**
	 * The person schema a request's `aanvrager` points to.
	 *
	 * @return Schema
	 */
	private function person(): Schema {
		$person = new Schema();
		$person->setId(12);
		$person->setProperties(['woonplaats' => ['type' => 'string'], 'naam' => ['type' => 'string']]);

		return $person;
	}//end person()

	/**
	 * The request schema being queried.
	 *
	 * @return Schema
	 */
	private function request(): Schema {
		$request = new Schema();
		$request->setId(7);
		$request->setProperties(
			[
				'aanvrager' => ['type' => 'string', 'format' => 'uuid', '$ref' => '#/components/schemas/person'],
				'titel' => ['type' => 'string'],
			]
		);

		return $request;
	}//end request()

	/**
	 * A target on the logging builder, with an organisation scope that logs.
	 *
	 * @param array<int, string> $log       The shared call log.
	 * @param array<int, int>    $schemaIds The register's own schema ids.
	 *
	 * @return RelatedRowFilterTarget
	 */
	private function target(array &$log, array $schemaIds=[]): RelatedRowFilterTarget {
		$register = new Register();
		$register->setId(1);
		$register->setSchemas($schemaIds);

		return new RelatedRowFilterTarget(
			qb: $this->loggingBuilder(log: $log),
			register: $register,
			organisationScopeFor: static function (Schema $schema, int $registerId) use (&$log): array {
				$log[] = 'scope ' . $schema->getId() . ' ' . $registerId;
				return ['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org-a']];
			}
		);
	}//end target()

	/**
	 * An applier that logs every collaborator call, in order, into $log.
	 *
	 * @param array<int, string>           $log      The shared call log.
	 * @param array<string, array<Schema>> $bySlug   What findBySlug returns per slug.
	 * @param array<int, bool>             $tables   Whether the table exists, per schema id.
	 * @param bool                         $readable What the property guard answers.
	 * @param Schema|null                  $byId     What find(id) returns; null throws.
	 * @param array<string, Schema>        $inIds    What findBySlugInIds returns per slug.
	 *
	 * @return RelatedRowQueryApplier The applier.
	 */
	private function loggingApplier(
		array &$log,
		array $bySlug,
		array $tables,
		bool $readable=true,
		?Schema $byId=null,
		array $inIds=[]
	): RelatedRowQueryApplier {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findBySlugInIds')->willReturnCallback(
			static function (string $slug, array $schemaIds) use (&$log, $inIds): ?Schema {
				$log[] = 'findBySlugInIds ' . $slug . ' ' . implode(',', $schemaIds);
				return ($inIds[$slug] ?? null);
			}
		);
		$schemaMapper->method('findBySlug')->willReturnCallback(
			static function (string $slug) use (&$log, $bySlug): array {
				$log[] = 'findBySlug ' . $slug;
				return ($bySlug[$slug] ?? []);
			}
		);
		$schemaMapper->method('find')->willReturnCallback(
			static function (int|string $id) use (&$log, $byId): Schema {
				$log[] = 'find ' . $id;
				if ($byId === null) {
					throw new RuntimeException('none');
				}

				return $byId;
			}
		);

		$tableHandler = $this->createMock(MagicTableHandler::class);
		$tableHandler->method('getTableNameForRegisterSchema')->willReturnCallback(
			static function (Register $register, Schema $schema) use (&$log): string {
				$log[] = 'tableName ' . $schema->getId();
				return 'openregister_table_' . $register->getId() . '_' . $schema->getId();
			}
		);
		$tableHandler->method('existsTableForRegisterSchema')->willReturnCallback(
			static function (Register $register, Schema $schema) use (&$log, $tables): bool {
				$log[] = 'tableExists ' . $schema->getId();
				return ($tables[$schema->getId()] ?? true);
			}
		);

		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('buildRbacPredicateForAlias')->willReturnCallback(
			static function (Schema $schema, AliasedRows $rows) use (&$log): string {
				$log[] = 'rbac ' . $rows->alias . ' ' . $rows->action . ' ' . $rows->tableName;
				return $rows->alias . '._owner = \'alice\'';
			}
		);

		$guard = $this->createMock(PropertyReadGuard::class);
		$guard->method('mayRead')->willReturnCallback(
			static function (Schema $schema, string $property) use (&$log, $readable): bool {
				$log[] = 'mayRead ' . $property;
				return $readable;
			}
		);

		return new RelatedRowQueryApplier(
			lookups: new RelatedRowLookups(schemaMapper: $schemaMapper, tableHandler: $tableHandler),
			db: $this->createMock(IDBConnection::class),
			logger: new NullLogger(),
			access: new RelatedRowAccess(rbac: $rbac, logger: new NullLogger(), guard: $guard)
		);
	}//end loggingApplier()

	/**
	 * A query builder that logs every call, in order, into $log.
	 *
	 * @param array<int, string> $log The shared call log.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function loggingBuilder(array &$log): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnCallback(
			static function (string $text) use (&$log): string {
				$log[] = 'createFunction ' . $text;
				return $text;
			}
		);
		$qb->method('setParameter')->willReturnCallback(
			static function (string $name, mixed $value) use (&$log, $qb): IQueryBuilder {
				$log[] = 'setParameter ' . $name . '=' . json_encode($value);
				return $qb;
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			static function (mixed $where) use (&$log, $qb): IQueryBuilder {
				$log[] = 'andWhere';
				return $qb;
			}
		);

		return $qb;
	}//end loggingBuilder()

	/**
	 * `_ref[aanvrager][woonplaats]` narrows by the referenced person's field, joined on the request's own property.
	 *
	 * @return void
	 */
	public function testARefBlockRunsAsTheForwardClauseOnTheReferencedSchema(): void {
		$log     = [];
		$applier = $this->loggingApplier(log: $log, bySlug: ['person' => [$this->person()]], tables: [], byId: $this->person());

		$applied = $applier->apply(
			target: $this->target(log: $log),
			query: ['_ref' => ['aanvrager' => ['woonplaats' => 'Zuiddrecht']]],
			schema: $this->request()
		);

		$this->assertSame(1, $applied);
		$this->assertSame(
			[
				'findBySlug person',
				'findBySlug 12',
				'find 12',
				'tableName 12',
				'tableExists 12',
				'mayRead woonplaats',
				'scope 12 1',
				'rbac rel0 read openregister_table_1_12',
				'setParameter rel0_org0="org-a"',
				'setParameter rel0_c0="Zuiddrecht"',
				'createFunction EXISTS (SELECT 1 FROM *PREFIX*openregister_table_1_12 rel0 WHERE rel0._uuid = t.`aanvrager` AND rel0._deleted IS NULL AND '
				. "((rel0._owner = 'alice') AND rel0._organisation IN (:rel0_org0)) AND rel0.`woonplaats` = :rel0_c0)",
				'andWhere',
			],
			$log
		);
	}//end testARefBlockRunsAsTheForwardClauseOnTheReferencedSchema()

	/**
	 * A `_ref` block and the equivalent `_referenced` block render the same clause.
	 *
	 * @return void
	 */
	/**
	 * A `$ref` slug two registers share resolves to the queried register's own schema.
	 *
	 * Globally the slug is ambiguous, which the instance-wide lookup refuses;
	 * inside the register the query runs in there is exactly one.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function testARefSlugResolvesInsideTheQueriedRegisterFirst(): void {
		$other = new Schema();
		$other->setId(40);
		$log     = [];
		$applier = $this->loggingApplier(log: $log, bySlug: ['person' => [$other, $this->person()], '12' => []], tables: [], byId: $this->person(), inIds: ['person' => $this->person()]);

		$applied = $applier->apply(
			target: $this->target(log: $log, schemaIds: [7, 12]),
			query: ['_ref' => ['aanvrager' => ['woonplaats' => 'Zuiddrecht']]],
			schema: $this->request()
		);

		$this->assertSame(1, $applied);
		$this->assertSame(['findBySlugInIds person 7,12', 'findBySlug 12', 'find 12', 'tableName 12'], array_slice($log, 0, 4));
		$this->assertNotContains('findBySlug person', $log);
	}//end testARefSlugResolvesInsideTheQueriedRegisterFirst()

	/**
	 * A slug the queried register does not carry falls through to the instance-wide lookup, unchanged.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function testARefSlugTheRegisterLacksFallsBackToTheGlobalLookup(): void {
		$log     = [];
		$applier = $this->loggingApplier(log: $log, bySlug: ['person' => [$this->person()]], tables: [], byId: $this->person());

		$applied = $applier->apply(
			target: $this->target(log: $log, schemaIds: [7]),
			query: ['_ref' => ['aanvrager' => ['woonplaats' => 'Zuiddrecht']]],
			schema: $this->request()
		);

		$this->assertSame(1, $applied);
		$this->assertSame(['findBySlugInIds person 7', 'findBySlug person', 'findBySlug 12', 'find 12'], array_slice($log, 0, 4));
	}//end testARefSlugTheRegisterLacksFallsBackToTheGlobalLookup()

	public function testARefBlockAndItsReferencedTwinRenderTheSameClause(): void {
		$refLog = [];
		$this->loggingApplier(log: $refLog, bySlug: ['person' => [$this->person()]], tables: [], byId: $this->person())->apply(
			target: $this->target(log: $refLog),
			query: ['_ref' => ['aanvrager' => ['woonplaats' => ['in' => ['Zuiddrecht', 'Oosterhout']]]]],
			schema: $this->request()
		);
		$twinLog = [];
		$this->loggingApplier(log: $twinLog, bySlug: [], tables: [], byId: $this->person())->apply(
			target: $this->target(log: $twinLog),
			query: ['_referenced' => ['12' => ['aanvrager' => ['woonplaats' => ['in' => ['Zuiddrecht', 'Oosterhout']]]]]]
		);

		$clauses = static fn (array $log): array => array_values(
			array_filter($log, static fn (string $line): bool => str_starts_with($line, 'createFunction') || str_starts_with($line, 'setParameter'))
		);
		$this->assertNotSame([], $clauses($refLog));
		$this->assertSame($clauses($twinLog), $clauses($refLog));
	}//end testARefBlockAndItsReferencedTwinRenderTheSameClause()

	/**
	 * Without the queried schema a `_ref` block cannot be read, so the query is refused untouched.
	 *
	 * @return void
	 */
	public function testARefBlockWithoutTheQueriedSchemaIsRefused(): void {
		$log = [];
		$applier = $this->loggingApplier(log: $log, bySlug: ['person' => [$this->person()]], tables: []);

		try {
			$applier->apply(target: $this->target(log: $log), query: ['_ref' => ['aanvrager' => ['woonplaats' => 'Z']]]);
			$this->fail('A _ref block without a schema was applied.');
		} catch (RelatedRowFilterNotSupportedException $e) {
			$this->assertSame('_ref filters need the schema being queried; narrow the query to one schema.', $e->getMessage());
		}

		$this->assertNotContains('andWhere', $log);
	}//end testARefBlockWithoutTheQueriedSchemaIsRefused()

	/**
	 * A property that is not a reference, or a referenced schema nobody can find, is refused untouched.
	 *
	 * @return void
	 */
	public function testAnUnreadableRefBlockIsRefusedNotDropped(): void {
		foreach (
			[
				[['_ref' => ['titel' => ['woonplaats' => 'Z']]], "the property 'titel' is not a reference"],
				[['_ref' => ['aanvrager' => ['woonplaats' => 'Z']]], 'cannot be found'],
			] as [$query, $fragment]
		) {
			$log = [];
			try {
				$this->loggingApplier(log: $log, bySlug: [], tables: [])->apply(target: $this->target(log: $log), query: $query, schema: $this->request());
				$this->fail('An unreadable _ref block was applied.');
			} catch (RelatedRowFilterNotSupportedException $e) {
				$this->assertStringContainsString($fragment, $e->getMessage());
			}

			$this->assertNotContains('andWhere', $log);
		}
	}//end testAnUnreadableRefBlockIsRefusedNotDropped()

	/**
	 * A field the referenced schema lacks is the caller's mistake: refused as the
	 * exception the API answers with HTTP 400, naming the field, and nothing applied.
	 *
	 * @return void
	 */
	public function testAMisspeltRefFieldIsRefusedAsABadRequest(): void {
		$log = [];
		try {
			$this->loggingApplier(log: $log, bySlug: ['person' => [$this->person()]], tables: [], byId: $this->person())->apply(
				target: $this->target(log: $log),
				query: ['_ref' => ['aanvrager' => ['woonplaatz' => 'Zuiddrecht']]],
				schema: $this->request()
			);
			$this->fail('A _ref block naming a field the referenced schema lacks was applied.');
		} catch (RelatedRowFilterNotSupportedException $e) {
			$this->assertStringContainsString("no field 'woonplaatz'", $e->getMessage());
			$this->assertInstanceOf(InvalidArgumentException::class, $e->getPrevious());
		}

		$this->assertNotContains('andWhere', $log);
	}//end testAMisspeltRefFieldIsRefusedAsABadRequest()

	/**
	 * A property holding a list of references joins through the list: the request
	 * matches when one person in its list satisfies the block, under that person
	 * schema's own access predicate.
	 *
	 * @return void
	 */
	public function testAListReferenceJoinsThroughTheList(): void {
		$request = $this->request();
		$request->setProperties(['betrokkenen' => ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'person']]]);
		$log = [];

		$applied = $this->loggingApplier(log: $log, bySlug: ['person' => [$this->person()]], tables: [], byId: $this->person())->apply(
			target: $this->target(log: $log),
			query: ['_ref' => ['betrokkenen' => ['woonplaats' => 'Zuiddrecht']]],
			schema: $request
		);

		$this->assertSame(1, $applied);
		$this->assertContains(
			'createFunction EXISTS (SELECT 1 FROM *PREFIX*openregister_table_1_12 rel0 WHERE JSON_CONTAINS(t.`betrokkenen`, JSON_QUOTE(rel0._uuid))'
			. " AND rel0._deleted IS NULL AND ((rel0._owner = 'alice') AND rel0._organisation IN (:rel0_org0)) AND rel0.`woonplaats` = :rel0_c0)",
			$log
		);
		$this->assertContains('rbac rel0 read openregister_table_1_12', $log);
		$this->assertSame('andWhere', end($log));
	}//end testAListReferenceJoinsThroughTheList()

	/**
	 * A uuid `$ref` is found by uuid when it is neither a slug nor an id.
	 *
	 * @return void
	 */
	public function testAUuidReferenceIsFoundByUuid(): void {
		$request = $this->request();
		$request->setProperties(['aanvrager' => ['type' => 'string', '$ref' => '5b1f3c1e-0000-4000-8000-0000000000aa']]);
		$log = [];

		$applied = $this->loggingApplier(log: $log, bySlug: [], tables: [], byId: $this->person())->apply(
			target: $this->target(log: $log),
			query: ['_ref' => ['aanvrager' => ['woonplaats' => 'Z']]],
			schema: $request
		);

		$this->assertSame(1, $applied);
		$this->assertContains('find 5b1f3c1e-0000-4000-8000-0000000000aa', $log);
	}//end testAUuidReferenceIsFoundByUuid()
}//end class
