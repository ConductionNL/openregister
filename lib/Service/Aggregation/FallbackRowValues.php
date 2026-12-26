<?php

/**
 * The row the aggregation's PHP path filters and counts: the object's data plus the metadata its filter names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Builds the PHP fallback path's row for one object.
 *
 * The native SQL path filters the magic table, where metadata such as `_created` or `_owner` are
 * columns next to the object's properties. The PHP path reads `ObjectEntity::getObject()`, which
 * holds only the properties, so a filter on a metadata column found nothing and dropped every row.
 * A report period (`_created`) then counted 0 on every metric the SQL path cannot express.
 *
 * This adds, for each filter key that starts with an underscore and that the object's own data does
 * not hold, the matching `@self` metadata value (`_created` -> `created`, `_schema_version` ->
 * `schemaVersion`). The object's own data keeps precedence.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
final class FallbackRowValues {

	/**
	 * The object's data plus the metadata values the filter names.
	 *
	 * @param ObjectEntity         $entity The stored object.
	 * @param array<string, mixed> $filter The resolved filter.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public function row(ObjectEntity $entity, array $filter): array {
		$row      = $entity->getObject();
		$metadata = null;
		foreach (array_keys($filter) as $field) {
			$field = (string) $field;
			if (str_starts_with($field, '_') === false || array_key_exists($field, $row) === true) {
				continue;
			}

			$metadata ??= $entity->getObjectArray();
			$key = self::metadataKey(column: $field);
			if (array_key_exists($key, $metadata) === true) {
				$row[$field] = $metadata[$key];
			}
		}

		return $row;
	}//end row()

	/**
	 * The `@self` key of a magic-table metadata column: `_schema_version` -> `schemaVersion`.
	 *
	 * @param string $column The column, with its leading underscore.
	 *
	 * @return string
	 */
	private static function metadataKey(string $column): string {
		return lcfirst(str_replace('_', '', ucwords(ltrim($column, '_'), '_')));
	}//end metadataKey()
}//end class
