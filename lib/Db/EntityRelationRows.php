<?php

/**
 * OpenRegister EntityRelationRows
 *
 * Turns database rows of entity relations into relations.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;

/**
 * Builds an EntityRelation from an insert row and normalises an anonymised-entity row.
 */
final class EntityRelationRows {

	/**
	 * The optional fields buildRelationFromRow() sets from a row, in order:
	 * [setter, cast, whether a null value leaves the field unset].
	 */
	private const ROW_FIELDS = [
		'fileId' => ['setFileId', 'int', true],
		'chunkId' => ['setChunkId', 'int', true],
		'objectId' => ['setObjectId', 'int', true],
		'emailId' => ['setEmailId', 'int', true],
		'positionStart' => ['setPositionStart', 'int', false],
		'positionEnd' => ['setPositionEnd', 'int', false],
		'confidence' => ['setConfidence', 'float', false],
		'detectionMethod' => ['setDetectionMethod', 'string', true],
		'context' => ['setContext', '?string', false],
		'role' => ['setRole', '?string', false],
		'anonymized' => ['setAnonymized', 'bool', false],
		'skipAnonymization' => ['setSkipAnonymization', 'bool', false],
		'bases' => ['setBases', 'raw', false],
		'capacity' => ['setCapacity', '?string', true],
		'capacitySource' => ['setCapacitySource', '?string', true],
	];

	/**
	 * Materialise an EntityRelation entity from a raw row array.
	 *
	 * Pulled out of `insertBatch` so the field-by-field setter mapping
	 * lives in one place. Unknown keys are silently ignored; missing
	 * required key (`entityId`) trigger an exception via the setter
	 * type-hint. The `openregister_entity_relations` table has no uuid
	 * column — relations are identified by their auto-increment `id`.
	 *
	 * @param array<string, mixed> $row Field values keyed by camelCase setter name.
	 *
	 * @return EntityRelation Populated, ready to insert.
	 */
	public function relationFromRow(array $row): EntityRelation {
		$relation = new EntityRelation();
		$relation->setEntityId((int)$row['entityId']);
		// phpcs:disable CustomSniffs.Functions.NamedParameters -- Entity __call breaks with named args.
		foreach (self::ROW_FIELDS as $field => [$setter, $cast]) {
			if ($this->rowFieldIsSkipped(row: $row, field: $field) === true) {
				continue;
			}

			$relation->$setter($this->castRowValue(value: $row[$field], cast: $cast));
		}

		// phpcs:enable
		$relation->setCreatedAt(new DateTime());
		if (($row['createdAt'] ?? null) !== null) {
			$relation->setCreatedAt($row['createdAt']);
		}

		return $relation;
	}//end relationFromRow()

	/**
	 * Whether a row field is left unset: it is absent, or null where ROW_FIELDS says null means "skip".
	 *
	 * @param array<string, mixed> $row Field values keyed by camelCase setter name.
	 * @param string $field A ROW_FIELDS key.
	 *
	 * @return bool True when the setter is not called.
	 */
	private function rowFieldIsSkipped(array $row, string $field): bool {
		return array_key_exists($field, $row) === false || (self::ROW_FIELDS[$field][2] === true && $row[$field] === null);
	}//end rowFieldIsSkipped()

	/**
	 * A row value cast for its field.
	 *
	 * @param mixed $value The value.
	 * @param string $cast One of int, float, string, ?string, bool or raw.
	 *
	 * @return mixed
	 */
	private function castRowValue(mixed $value, string $cast): mixed {
		if ($value === null && $cast === '?string') {
			return null;
		}

		if ($cast === '?string') {
			return (string)$value;
		}

		return match ($cast) {
			'int' => (int)$value,
			'float' => (float)$value,
			'string' => (string)$value,
			'bool' => (bool)$value,
			default => $value,
		};
	}//end castRowValue()

	/**
	 * Decode the `bases` column and the boolean flags of one anonymised-entity row.
	 *
	 * Doctrine returns `bases` as a JSON string; callers expect an array, or null
	 * when no bases were recorded or the value does not decode to an array. Some
	 * DB drivers return the flags as integers or strings.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return array<string, mixed> The normalised row.
	 */
	public function normaliseAnonymised(array $row): array {
		if (isset($row['bases']) === true && is_string($row['bases']) === true) {
			$row['bases'] = $this->decodeBasesColumn(json: $row['bases']);
		}

		// Normalise boolean-as-int values returned by some DB drivers.
		foreach (['skip_anonymization', 'anonymized'] as $flag) {
			if (isset($row[$flag]) === true) {
				$row[$flag] = (bool)$row[$flag];
			}
		}

		return $row;
	}//end normaliseAnonymised()

	/**
	 * The decoded `bases` column, or null when it is not a JSON array or object.
	 *
	 * @param string $json The stored column value.
	 *
	 * @return array|null The decoded bases.
	 */
	private function decodeBasesColumn(string $json): ?array {
		$decoded = json_decode($json, associative: true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return null;
	}//end decodeBasesColumn()
}//end class
