<?php

/**
 * Follows a reference property to the schema it points at.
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

/**
 * The referenced schema, the forward filter and the read check for a facet or order on a referenced field.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowReferenceFollow {

	/**
	 * The resolver and the access rules.
	 *
	 * @param RelatedRowSchemaResolver $resolver The schema lookup.
	 * @param RelatedRowAccess         $access   The property read rule and the related-row read check.
	 */
	public function __construct(
		private readonly RelatedRowSchemaResolver $resolver,
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

	/**
	 * The schema a reference property points at.
	 *
	 * @param ReferencedField $reference The property and field.
	 *
	 * @return Schema
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 */
	public function referencedSchema(ReferencedField $reference): Schema {
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->resolver->findSchema(name: $name));

		return $parser->facetTarget(property: $reference->property, field: $reference->field, schema: $reference->schema);
	}//end referencedSchema()

	/**
	 * The forward filter that follows the property to the referenced row.
	 *
	 * @param ReferencedField $reference  The property and field.
	 * @param Schema          $referenced The referenced schema.
	 *
	 * @return RelatedRowFilter
	 */
	public function forwardFilter(ReferencedField $reference, Schema $referenced): RelatedRowFilter {
		return (new RelatedRowFilterShape())->forProperty(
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
	 * Whether the caller may read both the reference property and the referenced field.
	 *
	 * @param ReferencedField  $reference  The property and field.
	 * @param RelatedRowFilter $filter     The forward filter.
	 * @param Schema           $referenced The referenced schema.
	 *
	 * @return bool
	 */
	public function mayFollow(ReferencedField $reference, RelatedRowFilter $filter, Schema $referenced): bool {
		if ($this->access->mayReadProperty(schema: $reference->schema, property: $reference->property) === false) {
			return false;
		}

		try {
			$this->access->assertReadable(filter: $filter, schema: $referenced);
		} catch (InvalidArgumentException $e) {
			// ExplicitRevealQueryException is one too: a value shown only on request is not counted.
			return false;
		}

		return true;
	}//end mayFollow()
}//end class
