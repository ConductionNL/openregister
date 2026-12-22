<?php

/**
 * The SQL a related-row filter or reference join adds to a query.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The SQL a related-row filter or a reference join adds to the outer query.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowSqlParts {

	/**
	 * The alias the list path gives the outer object row, which every clause joins to.
	 */
	public const OUTER_ALIAS = 't';

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowLookups    $lookups    The register/schema-to-table resolver.
	 * @param RelatedRowSubqueries $subqueries The EXISTS subquery builder and the SQL engine.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly RelatedRowSubqueries $subqueries,
	) {
	}//end __construct()

	/**
	 * The query and the engine a join onto the outer query runs with.
	 *
	 * @param RelatedRowFilterTarget $target The outer query, its register and scope resolver.
	 *
	 * @return RelatedRowApplyRun
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function applyRun(RelatedRowFilterTarget $target): RelatedRowApplyRun {
		return new RelatedRowApplyRun(
			qb: $target->qb,
			register: $target->register,
			organisationScopeFor: $target->organisationScopeFor,
			engine: $this->subqueries->engine
		);
	}//end applyRun()

	/**
	 * Narrow the run's query to no row when the schema has no table in the register yet.
	 *
	 * A schema that has never stored an object has no table yet, so no row can
	 * match. Same answer the list path gives for a missing table.
	 *
	 * @param RelatedRowApplyRun                     $run   The query.
	 * @param array{schema: Schema, register: Register} $table The related schema and the register it is read in.
	 *
	 * @return bool True when the query was narrowed to nothing.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function matchesNothing(RelatedRowApplyRun $run, array $table): bool {
		if ($this->tableExists(register: $table['register'], schema: $table['schema']) === true) {
			return false;
		}

		$run->qb->andWhere($run->qb->createFunction('1 = 0'));
		return true;
	}//end matchesNothing()

	/**
	 * Whether the schema has a table in the register yet.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function tableExists(Register $register, Schema $schema): bool {
		return $this->lookups->tableHandler->existsTableForRegisterSchema(register: $register, schema: $schema);
	}//end tableExists()

	/**
	 * The name of the schema's table in the register.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function tableName(Register $register, Schema $schema): string {
		return $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $schema);
	}//end tableName()

	/**
	 * Narrow the run's query by one block, over the related table it names, and bind the clause's parameters.
	 *
	 * @param RelatedRowApplyRun   $run   The query, its scope resolver and engine.
	 * @param array<string, mixed> $block The block (`filter`), the related `schema`, its `tableName`, `alias` and organisation `scope`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function narrowBy(RelatedRowApplyRun $run, array $block): void {
		$source   = new RelatedRowSource(schema: $block['schema'], tableName: $block['tableName'], alias: $block['alias'], scope: $block['scope']);
		$rendered = (new RelatedRowExistsClause())->render(filter: $block['filter'], subquery: $this->subqueries->subquery(run: $run, source: $source));
		foreach ($rendered['parameters'] as $name => $value) {
			$run->qb->setParameter($name, $value);
		}

		$run->qb->andWhere($run->qb->createFunction($rendered['sql']));
	}//end narrowBy()

	/**
	 * Join the referenced row of a forward filter onto the outer query and name its field.
	 *
	 * @param RelatedRowFilterTarget $join The query and the register the referenced row lives in.
	 * @param ReferencedRowJoin      $how  The forward filter, the referenced schema, the alias and the join type.
	 *
	 * @return string The SQL expression of the filter's field on the joined row.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function joinReferenced(RelatedRowFilterTarget $join, ReferencedRowJoin $how): string {
		$run      = $this->applyRun(target: $join);
		$source   = $this->referencedSource(join: $join, how: $how);
		$subquery = $this->subqueries->subquery(run: $run, source: $source);
		$clause   = new RelatedRowExistsClause();
		$joinOn   = $clause->joinOn(filter: $how->filter, subquery: $subquery);
		foreach ($joinOn['parameters'] as $name => $value) {
			$join->qb->setParameter($name, $value);
		}

		match ($how->joinType) {
			'leftJoin' => $join->qb->leftJoin(self::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
			default => $join->qb->innerJoin(self::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
		};

		return $clause->innerFieldExpression(subquery: $subquery, field: $how->filter->conditions[0]['field']);
	}//end joinReferenced()

	/**
	 * The referenced row's table, alias and organisation scope.
	 *
	 * @param RelatedRowFilterTarget $join The query and the register the referenced row lives in.
	 * @param ReferencedRowJoin      $how  The referenced schema and the alias.
	 *
	 * @return RelatedRowSource
	 */
	private function referencedSource(RelatedRowFilterTarget $join, ReferencedRowJoin $how): RelatedRowSource {
		$register = $join->register;
		return new RelatedRowSource(
			schema: $how->referenced,
			tableName: $this->tableName(register: $register, schema: $how->referenced),
			alias: $how->alias,
			scope: ($join->organisationScopeFor)($how->referenced, $register->getId())
		);
	}//end referencedSource()
}//end class
