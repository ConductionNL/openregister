<?php

/**
 * Reads uuids and payloads off the rows of a paginated search result.
 *
 * A search answers either entities or serialised object arrays, depending on
 * the path it took; this reads both, so callers need not care which.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * Row readers for a paginated search result.
 *
 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
 */
class SearchResultRows {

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
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function uuidOf(mixed $row): ?string {
		if (is_object($row) === true && method_exists($row, 'getUuid') === true) {
			return (string)$row->getUuid();
		}

		if (is_array($row) === true) {
			return $this->serialisedUuid(row: $row);
		}

		return null;
	}//end uuidOf()

	/**
	 * The uuid a serialised object array carries: `@self.id`, else `id`.
	 *
	 * @param array<string, mixed> $row A serialised object array.
	 *
	 * @return string|null The uuid, or null when it is missing, empty or not a string.
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	private function serialisedUuid(array $row): ?string {
		$uuid = (($row['@self']['id'] ?? null) ?? ($row['id'] ?? null));
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return null;
	}//end serialisedUuid()

	/**
	 * The object payloads of a search result.
	 *
	 * @param array $result The search result.
	 *
	 * @return array<int, array<string, mixed>> The payloads.
	 *
	 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
	 */
	public function payloads(array $result): array {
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
	}//end payloads()
}//end class
