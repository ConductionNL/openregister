<?php

/**
 * The declared path prefixes of one API version, normalised.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ApiVersion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ApiVersion;

use InvalidArgumentException;

/**
 * Normalises the path prefixes an API version declares.
 *
 * Built by {@see ApiVersion} at construction: each prefix gets one leading
 * slash and no trailing one, blanks and non-strings are dropped, duplicates
 * collapse, and a version left with no prefix is refused.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
final class ApiVersionPrefixes {

	/**
	 * Normalise declared path prefixes.
	 *
	 * @param array<int, mixed> $values The declared prefixes.
	 *
	 * @throws InvalidArgumentException When no usable prefix remains.
	 *
	 * @return array<int, string> The normalised prefixes.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function normalise(array $values): array {
		$normalised = [];
		foreach ($values as $value) {
			$prefix = $this->normalisedPrefix(value: $value);
			if ($prefix !== null) {
				$normalised[] = $prefix;
			}
		}

		if ($normalised === []) {
			throw new InvalidArgumentException('An API version must declare at least one path prefix.');
		}

		return array_values(array_unique($normalised));

	}//end normalise()

	/**
	 * One declared path prefix with a single leading slash and no trailing one; null for a non-string or blank.
	 *
	 * @param mixed $value The declared prefix.
	 *
	 * @return string|null The prefix.
	 */
	private function normalisedPrefix(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}

		return ('/' . trim($trimmed, '/'));

	}//end normalisedPrefix()

}//end class
