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
	 * Join the referenced row in the given register onto the outer query.
	 *
	 * @param RelatedRowApplyRun     $run      The query and engine.
	 * @param RelatedRowFilterTarget $target   The outer query and its scope resolver.
	 * @param Register               $register The register the referenced row lives in.
	 * @param ReferencedRowJoin      $how      The forward filter, the referenced schema, the alias and the join type.
	 *
	 * @return string The SQL expression of the filter's field on the joined row.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function join(RelatedRowApplyRun $run, RelatedRowFilterTarget $target, Register $register, ReferencedRowJoin $how): string {
		return $this->joinReferenced(run: $run, join: self::joinTarget(target: $target, register: $register), how: $how);
	}//end join()

	/**
	 * The outer query, read against the register the referenced row lives in.
	 *
	 * @param RelatedRowFilterTarget $target   The outer query and its scope resolver.
	 * @param Register               $register The register the referenced row lives in.
	 *
	 * @return RelatedRowFilterTarget
	 */
	private static function joinTarget(RelatedRowFilterTarget $target, Register $register): RelatedRowFilterTarget {
		return new RelatedRowFilterTarget(qb: $target->qb, register: $register, organisationScopeFor: $target->organisationScopeFor);
	}//end joinTarget()

	/**
	 * Join the referenced row of a forward filter onto the outer query and name its field.
	 *
	 * @param RelatedRowApplyRun     $run  The query and engine.
	 * @param RelatedRowFilterTarget $join The query and the register the referenced row lives in.
	 * @param ReferencedRowJoin      $how  The forward filter, the referenced schema, the alias and the join type.
	 *
	 * @return string The SQL expression of the filter's field on the joined row.
	 */
	private function joinReferenced(RelatedRowApplyRun $run, RelatedRowFilterTarget $join, ReferencedRowJoin $how): string {
		$source   = $this->referencedSource(join: $join, how: $how);
		$subquery = $this->sql->subquery(run: $run, source: $source);
		$clause   = new RelatedRowExistsClause();
		$joinOn   = $clause->joinOn(filter: $how->filter, subquery: $subquery);
		foreach ($joinOn['parameters'] as $name => $value) {
			$join->qb->setParameter($name, $value);
		}

		match ($how->joinType) {
			'leftJoin' => $join->qb->leftJoin(RelatedRowSql::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
			default => $join->qb->innerJoin(RelatedRowSql::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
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
			tableName: $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $how->referenced),
			alias: $how->alias,
			scope: ($join->organisationScopeFor)($how->referenced, $register->getId())
		);
	}//end referencedSource()
}//end class
