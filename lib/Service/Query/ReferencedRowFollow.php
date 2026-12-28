<?php

/**
 * Decides which row a reference property leads to, and whether the caller may follow it.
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
 * The schema and the forward filter a facet or a sort on `<property>.<field>` follows.
 *
 * The caller must be able to read both the reference property and the field it
 * leads to; otherwise a facet does not follow it and a sort is refused.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ReferencedRowFollow {

	/**
	 * The access rules and the schema resolver.
	 *
	 * @param RelatedRowAccess  $access  The access rules for the related rows.
	 * @param RelatedRowTargets $targets The schema and register resolver.
	 * @param RelatedRowQueryFilters $filters Shapes a forward filter by its reference property.
	 */
	public function __construct(
		private readonly RelatedRowAccess $access,
		private readonly RelatedRowTargets $targets,
		private readonly RelatedRowQueryFilters $filters,
	) {
	}//end __construct()

	/**
	 * The referenced schema and forward filter a facet follows, or null when the caller may not follow it.
	 *
	 * @param ReferencedField $reference The `<property>.<field>` the facet names.
	 *
	 * @return array{0: Schema, 1: RelatedRowFilter}|null
	 *
	 * @throws InvalidArgumentException When the reference cannot be read.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function forFacet(ReferencedField $reference): ?array {
		$referenced = $this->referencedSchema(reference: $reference);
		$filter     = $this->forwardFilter(reference: $reference, referenced: $referenced);
		if ($this->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			return null;
		}

		return [$referenced, $filter];
	}//end forFacet()

	/**
	 * The referenced schema and forward filter an order follows, refused when the order cannot follow them.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 * @param string          $key       The order key, as the refusal names it.
	 *
	 * @return array{0: Schema, 1: RelatedRowFilter}
	 *
	 * @throws RelatedRowFilterNotSupportedException When the property holds a list or may not be read.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function followedForOrder(ReferencedField $reference, string $key): array {
		$referenced = $this->orderedSchema(reference: $reference, key: $key);
		$filter     = $this->forwardFilter(reference: $reference, referenced: $referenced);
		if ($filter->throughList === true) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: \'%s\' holds a list of references.', $key, $reference->property)
			);
		}

		if ($this->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			throw new RelatedRowFilterNotSupportedException(message: sprintf('%s cannot be ordered on.', $key));
		}

		return [$referenced, $filter];
	}//end followedForOrder()

	/**
	 * Read the register an order follows into, refusing an unusable one as the order key's mistake.
	 *
	 * @param string             $key  The order key, as the refusal names it.
	 * @param callable(): Register $read Reads the register.
	 *
	 * @return Register
	 *
	 * @throws RelatedRowFilterNotSupportedException When the register cannot be found.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function refusedForOrder(string $key, callable $read): Register {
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

	/**
	 * The schema a reference property points to, checked to declare the field.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 */
	private function referencedSchema(ReferencedField $reference): Schema {
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->targets->findSchema(name: $name));

		return $parser->facetTarget(property: $reference->property, field: $reference->field, schema: $reference->schema);
	}//end referencedSchema()

	/**
	 * The referenced schema of an order key, refused under the order key's own name.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 * @param string          $key       The order key, `_order[<property>.<field>]`.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the property or field is unusable.
	 */
	private function orderedSchema(ReferencedField $reference, string $key): Schema {
		try {
			return $this->referencedSchema(reference: $reference);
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

	/**
	 * The forward filter naming the referenced field, shaped for the reference property.
	 *
	 * @param ReferencedField $reference  The queried schema, the reference property and the referenced field.
	 * @param Schema          $referenced The referenced schema.
	 *
	 * @return RelatedRowFilter
	 */
	private function forwardFilter(ReferencedField $reference, Schema $referenced): RelatedRowFilter {
		return $this->filters->shapedForProperty(
			schema: $reference->schema,
			filter: new RelatedRowFilter(
				schema: (string)$referenced->getId(),
				foreignKey: $reference->property,
				conditions: [['field' => $reference->field, 'operator' => 'eq', 'value' => null]],
				direction: RelatedRowFilter::DIRECTION_FORWARD
			)
		);
	}//end forwardFilter()

	/**
	 * Whether the caller may read the reference property and the referenced field.
	 *
	 * @param ReferencedField  $reference  The queried schema and the reference property.
	 * @param RelatedRowFilter $filter     The forward filter naming the field.
	 * @param Schema           $referenced The referenced schema.
	 *
	 * @return bool
	 */
	private function mayFollow(ReferencedField $reference, RelatedRowFilter $filter, Schema $referenced): bool {
		return $this->access->mayReadProperty(schema: $reference->schema, property: $reference->property) === true
			&& $this->mayFacetOn(filter: $filter, schema: $referenced) === true;
	}//end mayFollow()

	/**
	 * Whether the caller may count the referenced objects by the filter's field.
	 *
	 * @param RelatedRowFilter $filter The forward filter naming the field.
	 * @param Schema           $schema The referenced schema.
	 *
	 * @return bool
	 */
	private function mayFacetOn(RelatedRowFilter $filter, Schema $schema): bool {
		try {
			$this->access->assertReadable(filter: $filter, schema: $schema);
		} catch (InvalidArgumentException $e) {
			// ExplicitRevealQueryException is one too: a value shown only on request is not counted.
			return false;
		}

		return true;
	}//end mayFacetOn()
}//end class
