<?php

/**
 * Joins a referenced row onto the outer query.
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

/**
 * The SQL of a reference join: the referenced table, its access predicate and the join condition.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ReferencedRowJoinSql {

	/**
	 * The table resolver and the subquery builder.
	 *
	 * @param RelatedRowLookups $lookups The register/schema-to-table resolver; ReferencedRowJoiner
	 *                                   checks the referenced table through it too.
	 * @param RelatedRowSql     $sql     The subquery builder; ReferencedRowJoiner starts its runs with it.
	 */
	public function __construct(
		public readonly RelatedRowLookups $lookups,
		public readonly RelatedRowSql $sql,
	) {
	}//end __construct()

	/**
	 * Join the referenced row of a forward filter onto the outer query and name its field.
	 *
	 * @param RelatedRowApplyRun $run The outer query, its scope resolver and engine, in the register the
	 *                                referenced row lives in (RelatedRowApplyRun::inRegister).
	 * @param ReferencedRowJoin  $how The forward filter, the referenced schema, the alias and the join type.
	 *
	 * @return string The SQL expression of the filter's field on the joined row.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function join(RelatedRowApplyRun $run, ReferencedRowJoin $how): string {
		$source   = $this->referencedSource(run: $run, how: $how);
		$subquery = $this->sql->subquery(run: $run, source: $source);
		$clause   = new RelatedRowExistsClause();
		$joinOn   = $clause->joinOn(filter: $how->filter, subquery: $subquery);
		foreach ($joinOn['parameters'] as $name => $value) {
			$run->qb->setParameter($name, $value);
		}

		match ($how->joinType) {
			'leftJoin' => $run->qb->leftJoin(RelatedRowSql::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
			default => $run->qb->innerJoin(RelatedRowSql::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
		};

		return $clause->innerFieldExpression(subquery: $subquery, field: $how->filter->conditions[0]['field']);
	}//end join()

	/**
	 * The referenced row's table, alias and organisation scope.
	 *
	 * @param RelatedRowApplyRun $run The query, in the register the referenced row lives in.
	 * @param ReferencedRowJoin  $how The referenced schema and the alias.
	 *
	 * @return RelatedRowSource
	 */
	private function referencedSource(RelatedRowApplyRun $run, ReferencedRowJoin $how): RelatedRowSource {
		$register = $run->register;
		return new RelatedRowSource(
			schema: $how->referenced,
			tableName: $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $how->referenced),
			alias: $how->alias,
			scope: ($run->organisationScopeFor)($how->referenced, $register->getId())
		);
	}//end referencedSource()
}//end class
