<?php

/**
 * OpenRegister Schema Import — one outbound GET of the schema fetcher.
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
 * URL, request headers and byte cap of one GET.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FetchRequest {

	/**
	 * The URL.
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * The request headers.
	 *
	 * @var array<string, string>
	 */
	public readonly array $headers;

	/**
	 * Stop reading past this many bytes.
	 *
	 * @var int
	 */
	public readonly int $maxBytes;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: url, headers, maxBytes (headers and maxBytes optional).
	 */
	public function __construct(array $record) {
		$record = $record + ['headers' => [], 'maxBytes' => SchemaDocumentFetcher::MAX_BYTES];
		$this->url = $record['url'];
		$this->headers = $record['headers'];
		$this->maxBytes = $record['maxBytes'];
	}//end __construct()

	/**
	 * A copy for another URL with extra headers.
	 *
	 * @param string $url The URL.
	 * @param array<string, string> $extra Headers added for that URL.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function forUrl(string $url, array $extra): self {
		return new self(record: ['url' => $url, 'headers' => $extra + $this->headers, 'maxBytes' => $this->maxBytes]);
	}//end forUrl()

}//end class
