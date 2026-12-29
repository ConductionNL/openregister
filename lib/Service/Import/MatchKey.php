<?php

/**
 * OpenRegister MatchKey
 *
 * A declared import match key, normalised into the property names it lists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Turns a declared match key into a list of property names.
 *
 * The preview reads the key before it asks MatchLookupInterface for matches.
 * It is a pure function of the declared value that only the import preview
 * reads, so it lives beside the preview in Configuration, and the preview
 * needs no reference to Core's MatchResolver.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class MatchKey {

	/**
	 * Normalise a declared match key into a list of property names.
	 *
	 * A comma-separated string is split; every part is trimmed, blanks are
	 * dropped and repeats keep their first position.
	 *
	 * @param array<int, mixed>|string|null $matchKey The declared key.
	 *
	 * @return array<int, string> The property names, possibly empty.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public static function normalise(array|string|null $matchKey): array {
		if ($matchKey === null) {
			return [];
		}

		if (is_string($matchKey) === true) {
			$matchKey = explode(',', $matchKey);
		}

		return array_values(array_unique(self::trimmedParts(parts: $matchKey)));
	}//end normalise()

	/**
	 * The parts trimmed, blanks dropped, in order.
	 *
	 * @param array<int, mixed> $parts The key parts.
	 *
	 * @return array<int, string> The parts.
	 */
	private static function trimmedParts(array $parts): array {
		$trimmed = [];
		foreach ($parts as $part) {
			$part = trim((string) $part);
			if ($part !== '') {
				$trimmed[] = $part;
			}
		}

		return $trimmed;
	}//end trimmedParts()
}//end class
