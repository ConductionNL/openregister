<?php

/**
 * OpenRegister Schema Import — the one socket the schema fetcher opens.
 *
 * Sends a single GET without following redirects; SchemaDocumentFetcher
 * follows them itself so it can check every hop. An interface so the
 * fetcher's unit tests run on a fake transport.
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
 * A redirect-free HTTP GET.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
interface SchemaFetchTransport {

	/**
	 * Send one GET, never following a redirect.
	 *
	 * @param string $url The URL.
	 * @param array<string, string> $headers The request headers.
	 * @param int $maxBytes Stop reading past this many bytes.
	 *
	 * @return FetchResponse The response, also for 3xx, 4xx and 5xx.
	 *
	 * @throws \RuntimeException On DNS, TCP, TLS or timeout failure.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function send(string $url, array $headers, int $maxBytes): FetchResponse;

}//end interface
