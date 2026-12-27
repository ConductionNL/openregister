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

use OCA\OpenRegister\Db\Register;

/**
 * Joins the row a reference property points at, for a facet or an order on one of its fields.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowJoinWriter {

	/**
	 * The SQL pieces.
	 *
	 * @param RelatedRowSubqueries $subqueries The subquery and table lookups.
	 * @param RelatedRowRuns       $runs       Starts the pass the join belongs to.
	 */
	public function __construct(
		private readonly RelatedRowSubqueries $subqueries,
		private readonly RelatedRowRuns $runs,
	) {
	}//end __construct()

	/**
	 * Join the referenced table and return the SQL expression of the joined field.
	 *
	 * @param RelatedRowFilterTarget $target   The outer query.
	 * @param Register               $register The register the referenced rows live in.
	 * @param ReferencedRowJoin      $how      The filter, the referenced schema, the alias and the join type.
	 *
	 * @return string The SQL expression of the referenced field.
	 */
	public function join(RelatedRowFilterTarget $target, Register $register, ReferencedRowJoin $how): string {
		$run      = $this->runs->run(target: $target);
		$join     = new RelatedRowFilterTarget(qb: $target->qb, register: $register, organisationScopeFor: $target->organisationScopeFor);
		$source   = new RelatedRowSource(
			schema: $how->referenced,
			tableName: $this->subqueries->tableName(register: $register, schema: $how->referenced),
			alias: $how->alias,
			scope: ($join->organisationScopeFor)($how->referenced, $register->getId())
		);
		$subquery = $this->subqueries->subquery(run: $run, source: $source);
		$clause   = new RelatedRowExistsClause();
		$joinOn   = $clause->joinOn(filter: $how->filter, subquery: $subquery);
		foreach ($joinOn['parameters'] as $name => $value) {
			$join->qb->setParameter($name, $value);
		}

		match ($how->joinType) {
			'leftJoin' => $join->qb->leftJoin(RelatedRowQueryApplier::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
			default => $join->qb->innerJoin(RelatedRowQueryApplier::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
		};

		return $clause->innerFieldExpression(subquery: $subquery, field: $how->filter->conditions[0]['field']);
	}//end join()
}//end class
