<?php

/**
 * OpenRegister XwikiPageRows
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-xwiki/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Normalises xWiki provider rows into the page info shape `{ reference, title, space, url }` used by the link
 * rows and the picker.
 *
 * @spec openspec/specs/integration-xwiki/spec.md
 */
final class XwikiPageRows {

	/**
	 * Normalise one provider row.
	 *
	 * @param array<string,mixed> $row One normalised XwikiProvider row.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function normalise(array $row): array {
		$reference = (string)($row['reference'] ?? $row['id'] ?? '');

		return [
			'reference' => $reference,
			'title' => $this->orDefault(value: (string)($row['title'] ?? ''), default: $reference),
			'space' => (string)($row['space'] ?? ''),
			'url' => $this->optionalUrl(url: $row['url'] ?? null),
		];
	}//end normalise()

	/**
	 * Normalise the array rows of a provider list, skipping anything else.
	 *
	 * @param iterable<mixed> $rows Provider rows.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function normaliseAll(iterable $rows): array {
		$out = [];
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$out[] = $this->normalise(row: $row);
			}
		}

		return $out;
	}//end normaliseAll()

	/**
	 * A value, or the default when the value is empty.
	 *
	 * @param string $value   The value.
	 * @param string $default The fallback.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-xwiki/spec.md
	 */
	public function orDefault(string $value, string $default): string {
		if ($value === '') {
			return $default;
		}

		return $value;
	}//end orDefault()

	/**
	 * A provider url as a string, or null when it is null or empty.
	 *
	 * @param mixed $url Raw url value.
	 *
	 * @return string|null
	 */
	private function optionalUrl(mixed $url): ?string {
		if ($url === null || $url === '') {
			return null;
		}

		return (string)$url;
	}//end optionalUrl()
}//end class
