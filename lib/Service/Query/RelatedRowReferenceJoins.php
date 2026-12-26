<?php

/**
 * Joins the object a reference property points to, for a facet or an order.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;

/**
 * Joins the object a reference property points to onto the outer query, for a facet or an order on one of its fields.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowReferenceJoins {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowReferenceFollowing $following The referenced schema and forward filter, and the register lookups.
	 * @param RelatedRowSqlParts           $sql       The SQL the join adds.
	 */
	public function __construct(
		private readonly RelatedRowReferenceFollowing $following,
		private readonly RelatedRowSqlParts $sql,
	) {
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
		$referenced = $this->following->referencedSchema(reference: $reference);
		$filter     = $this->following->forwardFilter(reference: $reference, referenced: $referenced);
		if ($this->following->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			return null;
		}

		$run      = $this->sql->applyRun(target: $target);
		$register = $this->following->names->registerFor(queried: $run->register, filter: $filter);
		if ($this->sql->matchesNothing(run: $run, table: new RegisterSchema(register: $register, schema: $referenced)) === true) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: 'rf0', joinType: 'innerJoin');
		return $this->sql->joinReferenced(join: self::joinTarget(target: $target, register: $register), how: $how);
	}//end joinReferenceForFacet()

	/**
	 * One ordering on a referenced field, with the alias its joined row will carry.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 * @param string          $alias     The alias of the joined row, unique within the query.
	 *
	 * @return ReferencedOrder The ordering to hand to {@see joinReferenceForOrder()}.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function order(ReferencedField $reference, string $alias): ReferencedOrder {
		return new ReferencedOrder(reference: $reference, alias: $alias);
	}//end order()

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
	 * @param ReferencedOrder        $order     The reference to follow and the alias of its joined row.
	 *
	 * @return string The SQL expression of the referenced field to order by.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the order cannot follow the key.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function joinReferenceForOrder(RelatedRowFilterTarget $target, ReferencedOrder $order): string {
		$reference = $order->reference;
		$alias     = $order->alias;
		$key = sprintf('_order[%s.%s]', $reference->property, $reference->field);
		[$referenced, $filter] = $this->following->followedForOrder(reference: $reference, key: $key);

		$run      = $this->sql->applyRun(target: $target);
		$names    = $this->following->names;
		$register = self::refusedForOrder(key: $key, read: fn (): Register => $names->registerFor(queried: $run->register, filter: $filter));

		// No table yet: no referenced row exists, so every object sorts as empty.
		// Unlike a filter, an order never narrows the list.
		if ($this->sql->tableExists(table: new RegisterSchema(register: $register, schema: $referenced)) === false) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: $alias, joinType: 'leftJoin');
		return $this->sql->joinReferenced(join: self::joinTarget(target: $target, register: $register), how: $how);
	}//end joinReferenceForOrder()

	/**
	 * Read the register an order follows into, refusing an unusable one as the order key's mistake.
	 *
	 * @param string             $key  The order key, as the refusal names it.
	 * @param callable(): Register $read Reads the register.
	 *
	 * @return Register
	 *
	 * @throws RelatedRowFilterNotSupportedException When the register cannot be found.
	 */
	private static function refusedForOrder(string $key, callable $read): Register {
		try {
			return $read();
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: %s', $key, $e->getMessage()),
				code: 0,
				previous: $e
			);
		}
	}//end refusedForOrder()
}//end class
