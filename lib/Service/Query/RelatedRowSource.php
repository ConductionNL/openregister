<?php

/**
 * The related schema, its table and the alias its rows carry in the subquery.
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
 * What `RelatedRowAccess::predicate()` renders the access predicate for.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final readonly class RelatedRowSource {

	/**
	 * Bundle the source.
	 *
	 * @param Schema       $schema    The related schema.
	 * @param string       $tableName The bare related table, for the row predicate.
	 * @param string       $alias     The related row's alias.
	 * @param array<mixed> $scope     The organisation scope the list path decided for that table:
	 *                                `array{mode: string, uuids: array<int, string>}`. A mode the
	 *                                predicate does not know matches nothing.
	 */
	public function __construct(
		public Schema $schema,
		public string $tableName,
		public string $alias,
		public array $scope,
	) {
	}//end __construct()

	/**
	 * The properties a magic table stores as text: `string` without a date format.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-object-query-filters-on-rows-of-a-related-schema
	 */
	public function textColumns(): array {
		$text = [];
		foreach (($this->schema->getProperties() ?? []) as $name => $property) {
			if (is_array($property) === true
				&& ($property['type'] ?? null) === 'string'
				&& in_array(($property['format'] ?? null), ['date', 'date-time', 'datetime', 'time'], true) === false
			) {
				$text[] = (string) $name;
			}
		}

		return $text;
	}//end textColumns()
}//end class
