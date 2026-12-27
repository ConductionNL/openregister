<?php

/**
 * Joins referenced rows for a facet or an order on a referenced field.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;

/**
 * The facet and order joins through a reference property.
 *
 * A facet the caller may not follow is skipped; an order is refused instead,
 * because silently sorting on nothing would look like a working sort.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowReferenceJoins {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowReferenceFollow $follow     The referenced schema, forward filter and read check.
	 * @param RelatedRowSchemaResolver  $resolver   The register lookup.
	 * @param RelatedRowSubqueries      $subqueries The table lookups.
	 * @param RelatedRowJoinWriter      $writer     The join itself.
	 */
	public function __construct(
		private readonly RelatedRowReferenceFollow $follow,
		private readonly RelatedRowSchemaResolver $resolver,
		private readonly RelatedRowSubqueries $subqueries,
		private readonly RelatedRowJoinWriter $writer,
	) {
	}//end __construct()

	/**
	 * Inner-join the referenced row for a facet; null when the caller may not follow it.
	 *
	 * @param RelatedRowFilterTarget $target    The outer query.
	 * @param ReferencedField        $reference The property and field.
	 *
	 * @return string|null The field expression, 'NULL' when there is no table yet, null when refused.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 */
	public function facet(RelatedRowFilterTarget $target, ReferencedField $reference): ?string {
		$referenced = $this->follow->referencedSchema(reference: $reference);
		$filter     = $this->follow->forwardFilter(reference: $reference, referenced: $referenced);
		if ($this->follow->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			return null;
		}

		$register = $this->resolver->registerFor(current: $target->register, filter: $filter);
		if ($this->subqueries->tableExists(register: $register, schema: $referenced) === false) {
			// No table yet: no referenced row exists, so the facet matches nothing.
			$target->qb->andWhere($target->qb->createFunction('1 = 0'));
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: 'rf0', joinType: 'innerJoin');
		return $this->writer->join(target: $target, register: $register, how: $how);
	}//end facet()

	/**
	 * Left-join the referenced row for an order on one of its fields.
	 *
	 * @param RelatedRowFilterTarget $target    The outer query.
	 * @param ReferencedField        $reference The property and field.
	 * @param string                 $alias     The alias for the joined table.
	 *
	 * @return string The field expression, or 'NULL' when there is no table yet.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the order cannot follow the key.
	 */
	public function order(RelatedRowFilterTarget $target, ReferencedField $reference, string $alias): string {
		$key = sprintf('_order[%s.%s]', $reference->property, $reference->field);
		[$referenced, $filter] = $this->followedForOrder(reference: $reference, key: $key);

		$register = $this->registerForOrder(key: $key, current: $target->register, filter: $filter);

		// No table yet: no referenced row exists, so every object sorts as empty.
		// Unlike a filter, an order never narrows the list.
		if ($this->subqueries->tableExists(register: $register, schema: $referenced) === false) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: $alias, joinType: 'leftJoin');
		return $this->writer->join(target: $target, register: $register, how: $how);
	}//end order()

	/**
	 * The referenced schema and forward filter of an order, refused when they cannot be followed.
	 *
	 * @param ReferencedField $reference The property and field.
	 * @param string          $key       The order key, for the refusal.
	 *
	 * @return array{0: Schema, 1: RelatedRowFilter}
	 *
	 * @throws RelatedRowFilterNotSupportedException When the property holds a list or may not be read.
	 */
	private function followedForOrder(ReferencedField $reference, string $key): array {
		$referenced = $this->orderedSchema(reference: $reference, key: $key);
		$filter     = $this->follow->forwardFilter(reference: $reference, referenced: $referenced);
		if ($filter->throughList === true) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: \'%s\' holds a list of references.', $key, $reference->property)
			);
		}

		if ($this->follow->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			throw new RelatedRowFilterNotSupportedException(message: sprintf('%s cannot be ordered on.', $key));
		}

		return [$referenced, $filter];
	}//end followedForOrder()

	/**
	 * The register of an order's referenced rows, refused under the order key.
	 *
	 * @param string           $key     The order key.
	 * @param Register         $current The register being queried.
	 * @param RelatedRowFilter $filter  The forward filter.
	 *
	 * @return Register
	 *
	 * @throws RelatedRowFilterNotSupportedException When the register cannot be found.
	 */
	private function registerForOrder(string $key, Register $current, RelatedRowFilter $filter): Register {
		try {
			return $this->resolver->registerFor(current: $current, filter: $filter);
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: %s', $key, $e->getMessage()),
				code: 0,
				previous: $e
			);
		}
	}//end registerForOrder()

	/**
	 * The referenced schema of an order, refused under the order key.
	 *
	 * @param ReferencedField $reference The property and field.
	 * @param string          $key       The order key.
	 *
	 * @return Schema
	 *
	 * @throws RelatedRowFilterNotSupportedException When the property or field is unusable.
	 */
	private function orderedSchema(ReferencedField $reference, string $key): Schema {
		try {
			return $this->follow->referencedSchema(reference: $reference);
		} catch (InvalidArgumentException $e) {
			// The parser names the facet key it was written for; name the order key instead.
			$reason = (string)preg_replace('/^_facets\[[^\]]*\]\[[^\]]*\]:? */', '', $e->getMessage());
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: %s', $key, $reason),
				code: 0,
				previous: $e
			);
		}
	}//end orderedSchema()
}//end class
