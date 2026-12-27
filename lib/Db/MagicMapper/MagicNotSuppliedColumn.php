<?php

/**
 * MagicNotSuppliedColumn: keeps an object's `@notSupplied` record in its magic table.
 *
 * `@notSupplied` is a body key, not a schema property, so the per-schema table
 * had no column for it: a create accepted and echoed it, and the next read
 * returned the object without it. The record now lives in the `_not_supplied`
 * metadata column and is put back into the body on read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-a-property-records-that-a-value-was-not-supplied-with-a-reason-req-rgc-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\NotSuppliedHandler;

/**
 * Write and read the `_not_supplied` metadata column.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-a-property-records-that-a-value-was-not-supplied-with-a-reason-req-rgc-002
 */
final class MagicNotSuppliedColumn {

	/**
	 * The metadata column.
	 */
	public const COLUMN = '_not_supplied';

	/**
	 * The metadata field the column reads as, without its prefix.
	 */
	public const FIELD = 'not_supplied';

	/**
	 * The row with the object's not-supplied record in its column.
	 *
	 * Always written, so an update without the key clears an older record. A
	 * table the healer could not give the column keeps its row unchanged.
	 *
	 * @param array<string, mixed> $row            The prepared row.
	 * @param array<string, mixed> $objectData     The object body being saved.
	 * @param list<string>         $missingColumns Metadata columns the table lacks.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-a-property-records-that-a-value-was-not-supplied-with-a-reason-req-rgc-002
	 */
	public function withColumn(array $row, array $objectData, array $missingColumns): array {
		if (in_array(self::COLUMN, $missingColumns, true) === true) {
			return $row;
		}

		$declared = (new NotSuppliedHandler())->declared(object: $objectData);
		$row[self::COLUMN] = null;
		if ($declared !== []) {
			$row[self::COLUMN] = json_encode($declared);
		}

		return $row;
	}//end withColumn()

	/**
	 * Move the stored record from the row's metadata back into the object body.
	 *
	 * @param array<string, mixed> $metadata   The row's metadata, keyed by field without prefix.
	 * @param array<string, mixed> $objectData The object body read from the row.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The metadata without the field, and the body.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-a-property-records-that-a-value-was-not-supplied-with-a-reason-req-rgc-002
	 */
	public function intoBody(array $metadata, array $objectData): array {
		if (array_key_exists(self::FIELD, $metadata) === false) {
			return [$metadata, $objectData];
		}

		$stored = $metadata[self::FIELD];
		unset($metadata[self::FIELD]);

		$declared = self::declaredOf(stored: $stored);
		if ($declared !== []) {
			$objectData[Schema::NOT_SUPPLIED_KEY] = $declared;
		}

		return [$metadata, $objectData];
	}//end intoBody()

	/**
	 * The declared not-supplied reasons in a stored value, decoding it when it is JSON text.
	 *
	 * @param mixed $stored The value the column held.
	 *
	 * @return array<string, mixed> The declared reasons, or an empty array.
	 */
	private static function declaredOf(mixed $stored): array {
		if (is_string($stored) === true) {
			$stored = json_decode($stored, true);
		}

		if (is_array($stored) === false) {
			return [];
		}

		return (new NotSuppliedHandler())->declared(object: [Schema::NOT_SUPPLIED_KEY => $stored]);
	}//end declaredOf()
}//end class
