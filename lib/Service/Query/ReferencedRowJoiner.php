<?php

/**
 * Joins a referenced row onto the query for a facet or a sort.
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
 * Joins the row a reference property points at, so a facet or a sort can read its field.
 *
 * A reference the caller may not follow is not joined: a facet answers
 * nothing for it and a sort is refused.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ReferencedRowJoiner {

	/**
	 * The join SQL builder, made from the lookups and the subquery builder.
	 *
	 * @var ReferencedRowJoinSql
	 */
	private readonly ReferencedRowJoinSql $joinSql;

	/**
	 * The lookups, the resolver, the SQL builders and the follow rules.
	 *
	 * @param RelatedRowLookups      $lookups The register/schema-to-table resolver.
	 * @param RelatedRowTargets      $targets The schema and register resolver.
	 * @param RelatedRowSql          $sql     The run and subquery builder.
	 * @param RelatedRowClauseWriter $writer  Makes the query match nothing when the referenced table is missing.
	 * @param ReferencedRowFollow    $follow  Which row a reference leads to, and whether it may be followed.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly RelatedRowTargets $targets,
		private readonly RelatedRowSql $sql,
		private readonly RelatedRowClauseWriter $writer,
		private readonly ReferencedRowFollow $follow,
	) {
		$this->joinSql = new ReferencedRowJoinSql(lookups: $lookups, sql: $sql);
	}//end __construct()

	/**
	 * Join the object a reference property points to, for a facet over one of its fields.
	 *
	 * `_facets[_ref][<property>][<field>]` counts the queried objects per value
	 * of `<field>` on the object `<property>` points to. The referenced row is
	 * INNER JOINed under the same join, soft-delete exclusion, access predicate
	 * and organisation scope a `_ref` filter's EXISTS clause carries, so a
	 * referenced object the caller may not read adds no bucket and no count.
	 *
	 * Refuses (HTTP 400) what the filter refuses. A reference property or field
	 * the caller may not read returns null, and the facet is omitted, the way
	 * a facet over an unreadable property of the queried schema is.
	 *
	 * @param RelatedRowFilterTarget $target    The outer query (aliased `t`), its register and scope resolver.
	 * @param ReferencedField        $reference The queried schema, the reference property and the referenced field.
	 *
	 * @return string|null The SQL expression of the referenced field to group by, or null to omit the facet.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function joinReferenceForFacet(RelatedRowFilterTarget $target, ReferencedField $reference): ?string {
		$followed = $this->follow->forFacet(reference: $reference);
		if ($followed === null) {
			return null;
		}

		[$referenced, $filter] = $followed;

		$run      = $this->sql->applyRun(target: $target);
		$register = $this->targets->registerFor(outer: $run->register, filter: $filter);
		if ($this->writer->matchesNothing(run: $run, schema: $referenced, register: $register) === true) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: 'rf0', joinType: 'innerJoin');
		return $this->joinSql->join(run: $run, target: $target, register: $register, how: $how);
	}//end joinReferenceForFacet()

	/**
	 * Join the object a reference property points to, for an order on one of its fields.
	 *
	 * `_order[<property>.<field>]` orders the queried objects by `<field>` of the
	 * object `<property>` points to, the way `_extend` reads it. The referenced
	 * row is LEFT JOINed under the same join, soft-delete exclusion, access
	 * predicate and organisation scope as a facet over it, so an object whose
	 * reference is empty, gone or unreadable stays in the list and sorts as if
	 * the field were empty.
	 *
	 * 🔴 REFUSE, DO NOT IGNORE (#3676). A dotted key the order cannot follow
	 * used to be skipped: a 200, the full set, in an arbitrary order, and a sort
	 * control that did nothing. It is now a 400 naming the key: a property that
	 * is no single reference, a field the referenced schema does not declare,
	 * or a property or field the caller may not read.
	 *
	 * @param RelatedRowFilterTarget $target    The outer query (aliased `t`), its register and scope resolver.
	 * @param ReferencedField        $reference The queried schema, the reference property and the referenced field.
	 * @param string                 $alias     The alias of the joined row, unique within the query.
	 *
	 * @return string The SQL expression of the referenced field to order by.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the order cannot follow the key.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function joinReferenceForOrder(RelatedRowFilterTarget $target, ReferencedField $reference, string $alias): string {
		$key = sprintf('_order[%s.%s]', $reference->property, $reference->field);
		[$referenced, $filter] = $this->follow->followedForOrder(reference: $reference, key: $key);

		$run      = $this->sql->applyRun(target: $target);
		$register = $this->follow->refusedForOrder(
			key: $key,
			read: fn (): Register => $this->targets->registerFor(outer: $run->register, filter: $filter)
		);

		// No table yet: no referenced row exists, so every object sorts as empty.
		// Unlike a filter, an order never narrows the list.
		if ($this->lookups->tableHandler->existsTableForRegisterSchema(register: $register, schema: $referenced) === false) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: $alias, joinType: 'leftJoin');
		return $this->joinSql->join(run: $run, target: $target, register: $register, how: $how);
	}//end joinReferenceForOrder()
}//end class
