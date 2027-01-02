<?php

/**
 * The referenced schema and forward filter a reference property is followed through.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;

/**
 * The referenced schema and forward filter a reference property is followed through, refused when unusable.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowReferenceFollowing {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowNames  $names  The schema lookups.
	 * @param RelatedRowAccess $access The property read rules.
	 */
	public function __construct(
		public readonly RelatedRowNames $names,
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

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
	 * The schema a reference property points to, checked to declare the field.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function referencedSchema(ReferencedField $reference): Schema {
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->names->findSchema(name: $name));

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
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function forwardFilter(ReferencedField $reference, Schema $referenced): RelatedRowFilter {
		return $this->shapedForProperty(
			schema: $reference->schema,
			filter: new RelatedRowFilter(
				schema: (string)$referenced->getId(),
				foreignKey: $reference->property,
				conditions: [['field' => $reference->field, 'operator' => 'eq', 'value' => null]],
				link: new RelatedRowLink(direction: RelatedRowFilter::DIRECTION_FORWARD)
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
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function mayFollow(ReferencedField $reference, RelatedRowFilter $filter, Schema $referenced): bool {
		return $this->access->mayReadProperty(schema: $reference->schema, property: $reference->property) === true
			&& $this->mayFacetOn(filter: $filter, schema: $referenced) === true;
	}//end mayFollow()

	/**
	 * Refuse a block the caller may not read in the related schema.
	 *
	 * @param RelatedRowFilter $filter The block.
	 * @param Schema           $schema The related schema.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it may not be read.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function assertReadable(RelatedRowFilter $filter, Schema $schema): void {
		$this->access->assertReadable(filter: $filter, schema: $schema);
	}//end assertReadable()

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

	/**
	 * The filter shaped by its reference property: through the list, and in the register it names.
	 *
	 * A property holding one uuid joins by equality; a property holding a list
	 * joins by JSON containment, so the object matches when ANY referenced
	 * object in its list satisfies every condition of the block. A property
	 * naming a `register` reads the referenced schema there (D-4); without one
	 * the referenced schema is read in the queried register.
	 *
	 * @param Schema           $schema The schema being queried.
	 * @param RelatedRowFilter $filter The forward filter of one `_ref` block.
	 *
	 * @return RelatedRowFilter
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function shapedForProperty(Schema $schema, RelatedRowFilter $filter): RelatedRowFilter {
		$config = ($schema->getProperties()[$filter->foreignKey] ?? []);
		if (is_array($config) === false) {
			return $filter;
		}

		return new RelatedRowFilter(
			schema: $filter->schema,
			foreignKey: $filter->foreignKey,
			conditions: $filter->conditions,
			link: new RelatedRowLink(
				direction: $filter->direction,
				throughList: (($config['type'] ?? null) === 'array'),
				register: ReferenceRegister::of(config: $config)
			)
		);
	}//end shapedForProperty()
}//end class
