<?php

/**
 * CredentialRequestValues — coerces caller-supplied credential request params.
 *
 * The allowedApps list on create/update and the headers/body a broker call forwards arrive
 * as untyped request params; this class turns them into the shapes the broker accepts.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

/**
 * Pure coercion of the credential endpoints' loosely typed request params.
 */
final class CredentialRequestValues {
	/**
	 * Coerce a caller-supplied allowedApps value into a string array.
	 *
	 * @param mixed $value The raw param value.
	 *
	 * @return array<int, string> The sanitised app-id list.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function allowedApps(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$apps = [];
		foreach ($value as $entry) {
			if (is_string($entry) === true && $entry !== '') {
				$apps[] = $entry;
			}
		}

		return $apps;
	}//end allowedApps()

	/**
	 * Coerce a caller-supplied headers value into a string=>string map.
	 *
	 * @param mixed $value The raw param value.
	 *
	 * @return array<string, string> The sanitised header map.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function headers(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$headers = [];
		foreach ($value as $key => $entry) {
			if ($this->isHeaderPair(key: $key, entry: $entry) === true) {
				$headers[$key] = (string)$entry;
			}
		}

		return $headers;
	}//end headers()

	/**
	 * Whether one header entry is a string name with a string or numeric value.
	 *
	 * @param mixed $key   The header name.
	 * @param mixed $entry The header value.
	 *
	 * @return bool True when the pair is forwarded.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function isHeaderPair(mixed $key, mixed $entry): bool {
		return is_string($key) === true && (is_string($entry) === true || is_numeric($entry) === true);
	}//end isHeaderPair()

	/**
	 * Coerce a caller-supplied body value into a raw string or null.
	 *
	 * @param mixed $value The raw param value.
	 *
	 * @return string|null The request body, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function body(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		if (is_array($value) === true) {
			$encoded = json_encode($value);
			if ($encoded !== false) {
				return $encoded;
			}
		}

		return null;
	}//end body()
}//end class
