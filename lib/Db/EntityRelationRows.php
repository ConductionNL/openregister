<?php

/**
 * OpenRegister EntityRelationRows
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;

/**
 * The shapes of entity-relation rows on their way in and out of the database:
 * an insert row becomes an EntityRelation, and the raw rows of the per-file
 * reads become the arrays the callers expect.
 *
 * Pure functions over arrays, no storage. Split out of EntityRelationMapper to
 * bring its weighted method count down; the mapper keeps the queries.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationRows {
	/**
	 * The optional fields fromInsertRow() sets from a row, in order:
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
	 * Decode the `bases` column and the boolean flags of one anonymised-entity row.
	 *
	 * Doctrine returns `bases` as a JSON string; callers expect an array, or null
	 * when no bases were recorded or the value does not decode to an array. Some
	 * DB drivers return the flags as integers or strings.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return array<string, mixed> The normalised row.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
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

	/**
	 * Map entity rows by value to their id and type; the first row of a value wins
	 * and rows without a value are left out.
	 *
	 * @param array<int, array<string, mixed>> $rows The `e.id`, `e.type`, `e.value` rows.
	 *
	 * @return array<string, array{id: int, type: string}> Map keyed by entity value.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function entityIdsByValue(array $rows): array {
		$map = [];
		foreach ($rows as $row) {
			$value = (string)($row['value'] ?? '');
			if ($value === '' || isset($map[$value]) === true) {
				continue;
			}

			$map[$value] = [
				'id' => (int)($row['id'] ?? 0),
				'type' => (string)($row['type'] ?? ''),
			];
		}

		return $map;
	}//end entityIdsByValue()

	/**
	 * One relation position row as integers.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{entity_id: int, file_id: int, position_start: int}
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function positionRecord(array $row): array {
		return [
			'entity_id' => (int)($row['entity_id'] ?? 0),
			'file_id' => (int)($row['file_id'] ?? 0),
			'position_start' => (int)($row['position_start'] ?? 0),
		];
	}//end positionRecord()

	/**
	 * Materialise an EntityRelation entity from a raw row array.
	 *
	 * Used by `EntityRelationMapper::insertBatch()` so the field-by-field setter mapping
	 * lives in one place. Unknown keys are silently ignored; missing
	 * required key (`entityId`) trigger an exception via the setter
	 * type-hint. The `openregister_entity_relations` table has no uuid
	 * column — relations are identified by their auto-increment `id`.
	 *
	 * @param array<string, mixed> $row Field values keyed by camelCase setter name.
	 *
	 * @return EntityRelation Populated, ready to insert.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function fromInsertRow(array $row): EntityRelation {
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
	}//end fromInsertRow()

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
}//end class
