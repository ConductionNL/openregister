<?php

/**
 * The uuids and payloads of a vocabulary search result, in either row shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

/**
 * Reads SearchDictionaryProvider's concept and scheme rows: an entity with
 * getUuid()/getObject(), or a serialised object array.
 *
 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
 */
final class VocabularyRows {

	/**
	 * The uuid of the first result row that carries one.
	 *
	 * @param array<string, mixed> $result A paginated search result.
	 *
	 * @return string|null The uuid, or null when no row carries one.
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function firstUuid(array $result): ?string {
		foreach (($result['results'] ?? []) as $row) {
			$uuid = $this->uuidOf(row: $row);
			if ($uuid !== null) {
				return $uuid;
			}
		}

		return null;
	}//end firstUuid()

	/**
	 * The uuid one search row carries, in either row shape.
	 *
	 * @param mixed $row An entity with getUuid(), or a serialised object array.
	 *
	 * @return string|null The uuid, or null when the row carries no usable one.
	 */
	private function uuidOf(mixed $row): ?string {
		if (is_object($row) === true && method_exists($row, 'getUuid') === true) {
			return (string)$row->getUuid();
		}

		if (is_array($row) === false) {
			return null;
		}

		return $this->uuidOfArray(row: $row);
	}//end uuidOf()

	/**
	 * The uuid a serialised object array carries, `@self.id` before `id`.
	 *
	 * @param array $row The serialised object.
	 *
	 * @return string|null The uuid, or null when it is not a non-empty string.
	 */
	private function uuidOfArray(array $row): ?string {
		$uuid = (($row['@self']['id'] ?? null) ?? ($row['id'] ?? null));
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return null;
	}//end uuidOfArray()

	/**
	 * The object payloads of a search result.
	 *
	 * @param array $result The search result.
	 *
	 * @return array<int, array<string, mixed>> The payloads.
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function rowsOf(array $result): array {
		$rows = [];
		foreach (($result['results'] ?? []) as $row) {
			if (is_object($row) === true && method_exists($row, 'getObject') === true) {
				$rows[] = (array)$row->getObject();
				continue;
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rowsOf()
}//end class
