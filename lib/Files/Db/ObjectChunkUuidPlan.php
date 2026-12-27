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
 * @spec openspec/changes/text-extraction-object-chunk-key/specs/text-extraction/spec.md
 */
final class ObjectChunkUuidPlan {
	/**
	 * Constructor.
	 *
	 * @param array<int, string> $stamps The uuid to stamp, by source id.
	 * @param array<int, int>    $drops  The source ids whose chunks are dropped and extracted again.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $stamps,
		public readonly array $drops,
	) {
	}//end __construct()

	/**
	 * Plan the backfill from the metadata chunks of the object chunks still without a uuid.
	 *
	 * @param iterable<array{source_id: int|string, text_content: string|null}> $metadataRows The metadata chunks.
	 * @param iterable<int|string>                                               $sourceIds    Every object source id with chunks still without a uuid.
	 *
	 * @return self The plan.
	 */
	public static function fromRows(iterable $metadataRows, iterable $sourceIds): self {
		$uuids = [];
		foreach ($metadataRows as $row) {
			$uuids[(int) $row['source_id']][] = self::uuidOf(textContent: $row['text_content']);
		}

		$stamps = [];
		$drops  = [];
		foreach ($sourceIds as $sourceId) {
			$named = array_values(array_unique(array_filter($uuids[(int) $sourceId] ?? [], 'is_string')));
			if (count($named) === 1 && in_array(null, $uuids[(int) $sourceId], true) === false) {
				$stamps[(int) $sourceId] = $named[0];
				continue;
			}

			$drops[] = (int) $sourceId;
		}

		return new self(stamps: $stamps, drops: array_values(array_unique($drops)));
	}//end fromRows()

	/**
	 * The object uuid a metadata chunk's JSON summary names, or null when it names none.
	 *
	 * @param string|null $textContent The metadata chunk's text.
	 *
	 * @return string|null The uuid.
	 */
	private static function uuidOf(?string $textContent): ?string {
		$summary  = json_decode((string) $textContent, true);
		$metadata = null;
		if (is_array($summary) === true) {
			$metadata = ($summary['file_metadata'] ?? null);
		}

		$uuid = null;
		if (is_array($metadata) === true) {
			$uuid = ($metadata['uuid'] ?? null);
		}

		if (is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOf()
}//end class
