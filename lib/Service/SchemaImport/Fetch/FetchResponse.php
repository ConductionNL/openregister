<?php

/**
 * OpenRegister Schema Import — one raw HTTP response of the schema fetcher.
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
 * Status, lowercase headers and body of one response.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FetchResponse {

	/**
	 * Constructor.
	 *
	 * @param int $status The HTTP status.
	 * @param array<string, string> $headers The headers, keys lowercase.
	 * @param string $body The body (possibly cut at the byte cap plus one).
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $headers,
		public readonly string $body,
	) {
	}//end __construct()

	/**
	 * One header, case-insensitive, or null.
	 *
	 * @param string $name The header name.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function header(string $name): ?string {
		return ($this->headers[strtolower($name)] ?? null);
	}//end header()

}//end class
