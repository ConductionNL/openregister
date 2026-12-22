<?php

/**
 * OpenRegister Schema Import — a redirect target resolved against the URL that answered.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

/**
 * Resolves a Location header (absolute, root-relative or relative) against the URL it came from.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class RedirectLocation {

	/**
	 * Constructor.
	 *
	 * @param string $base The URL that answered with the redirect.
	 */
	public function __construct(
		private readonly string $base,
	) {
	}//end __construct()

	/**
	 * The absolute target.
	 *
	 * @param string $location The Location header.
	 *
	 * @return string The URL.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function resolve(string $location): string {
		if (preg_match('#^https?://#i', $location) === 1) {
			return $location;
		}

		$parts = parse_url($this->base);
		$origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $this->port(parts: $parts);
		if (str_starts_with($location, '/') === true) {
			return $origin . $location;
		}

		return $origin . rtrim(dirname($parts['path'] ?? '/'), '/') . '/' . $location;
	}//end resolve()

	/**
	 * The ':port' suffix, or ''.
	 *
	 * @param array<string, mixed>|false $parts The parsed base.
	 *
	 * @return string The suffix.
	 */
	private function port(array|false $parts): string {
		if (isset($parts['port']) === false) {
			return '';
		}

		return ':' . $parts['port'];
	}//end port()

}//end class
