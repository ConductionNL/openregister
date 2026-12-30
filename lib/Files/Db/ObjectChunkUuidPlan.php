<?php

/**
 * ObjectChunkUuidPlan: which object chunks get their object's uuid, and which are dropped.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

/**
 * Plans the backfill of `source_uuid` on existing object chunks (D-3 of text-extraction-object-chunk-key).
 *
 * An object chunk row carries no uuid of its own, but every extraction writes one metadata chunk
 * (`chunk_index = -1`) whose text is a JSON summary with the object's uuid in `file_metadata.uuid`.
 * Because a numeric `source_id` repeats across magic tables, one id can hold the chunks of more than
 * one object. An id whose metadata chunks name exactly one uuid is stamped with it. An id whose
 * metadata names no uuid, or several, cannot be told apart: its chunks are dropped and the id is
 * extracted again, so the next extraction writes them under the new key.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */
final class ObjectChunkUuidPlan {
	/**
	 * The uuid to stamp, by source id.
	 *
	 * @var array<int, string>
	 */
	public readonly array $stamps;

	/**
	 * The source ids whose chunks are dropped and extracted again.
	 *
	 * @var array<int, int>
	 */
	public readonly array $drops;

	/**
	 * Plan the backfill from the metadata chunks of the object chunks still without a uuid.
	 *
	 * @param iterable<array{source_id: int|string, text_content: string|null}> $metadataRows The metadata chunks.
	 * @param iterable<int|string>                                               $sourceIds    Every object source id with chunks still without a uuid.
	 *
	 * @return void
	 */
	public function __construct(iterable $metadataRows, iterable $sourceIds) {
		$uuids  = self::uuidsBySource(metadataRows: $metadataRows);
		$stamps = [];
		$drops  = [];
		foreach ($sourceIds as $sourceId) {
			$uuid = self::onlyUuid(named: ($uuids[(int) $sourceId] ?? []));
			if ($uuid === null) {
				$drops[] = (int) $sourceId;
				continue;
			}

			$stamps[(int) $sourceId] = $uuid;
		}

		$this->stamps = $stamps;
		$this->drops  = array_values(array_unique($drops));
	}//end __construct()

	/**
	 * What each source id's metadata chunks name as the object's uuid (null for one that names none).
	 *
	 * @param iterable<array{source_id: int|string, text_content: string|null}> $metadataRows The metadata chunks.
	 *
	 * @return array<int, array<int, string|null>> The named uuids, by source id.
	 */
	private static function uuidsBySource(iterable $metadataRows): array {
		$uuids = [];
		foreach ($metadataRows as $row) {
			$uuids[(int) $row['source_id']][] = self::uuidOf(textContent: $row['text_content']);
		}

		return $uuids;
	}//end uuidsBySource()

	/**
	 * The one uuid a source id's metadata chunks agree on, or null when they name none, several, or not all name one.
	 *
	 * @param array<int, string|null> $named The uuids the metadata chunks name.
	 *
	 * @return string|null The uuid.
	 */
	private static function onlyUuid(array $named): ?string {
		$distinct = array_values(array_unique(array_filter($named, 'is_string')));
		if (count($distinct) !== 1 || in_array(null, $named, true) === true) {
			return null;
		}

		return $distinct[0];
	}//end onlyUuid()

	/**
	 * The object uuid a metadata chunk's JSON summary names, or null when it names none.
	 *
	 * @param string|null $textContent The metadata chunk's text.
	 *
	 * @return string|null The uuid.
	 */
	private static function uuidOf(?string $textContent): ?string {
		$uuid = self::nested(value: json_decode((string) $textContent, true), keys: ['file_metadata', 'uuid']);
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return null;
	}//end uuidOf()

	/**
	 * A value read down nested arrays, or null where a level is not an array.
	 *
	 * @param mixed              $value The decoded value.
	 * @param array<int, string> $keys  The keys to follow.
	 *
	 * @return mixed The value found.
	 */
	private static function nested(mixed $value, array $keys): mixed {
		foreach ($keys as $key) {
			if (is_array($value) === false) {
				return null;
			}

			$value = ($value[$key] ?? null);
		}

		return $value;
	}//end nested()
}//end class
