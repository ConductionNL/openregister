<?php

/**
 * Shapes a related-row filter by the property it follows.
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

use OCA\OpenRegister\Db\Schema;

/**
 * Gives a reference filter the list flag and the register its property declares.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowFilterShape {

	/**
	 * Shape a filter by the property it follows on the queried schema.
	 *
	 * @param Schema           $schema The schema whose property the filter follows.
	 * @param RelatedRowFilter $filter The filter as parsed.
	 *
	 * @return RelatedRowFilter The filter, with `throughList` and `register` from the property.
	 */
	public function forProperty(Schema $schema, RelatedRowFilter $filter): RelatedRowFilter {
		$config = ($schema->getProperties()[$filter->foreignKey] ?? []);
		if (is_array($config) === false) {
			return $filter;
		}

		return new RelatedRowFilter(
			schema: $filter->schema,
			foreignKey: $filter->foreignKey,
			conditions: $filter->conditions,
			direction: $filter->direction,
			throughList: (($config['type'] ?? null) === 'array'),
			register: ReferenceRegister::of(config: $config)
		);
	}//end forProperty()

	/**
	 * Shape every filter by the property it follows.
	 *
	 * @param Schema                 $schema  The schema whose properties the filters follow.
	 * @param list<RelatedRowFilter> $filters The filters as parsed.
	 *
	 * @return list<RelatedRowFilter>
	 */
	public function forProperties(Schema $schema, array $filters): array {
		return array_map(
			fn (RelatedRowFilter $filter): RelatedRowFilter => $this->forProperty(schema: $schema, filter: $filter),
			$filters
		);
	}//end forProperties()
}//end class
