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
	 * The HTTP status.
	 *
	 * @var int
	 */
	public readonly int $status;

	/**
	 * The headers, keys lowercase.
	 *
	 * @var array<string, string>
	 */
	public readonly array $headers;

	/**
	 * The body (possibly cut at the byte cap plus one).
	 *
	 * @var string
	 */
	public readonly string $body;

	/**
	 * The URL that answered ('' until the follower sets it).
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: status, headers, body, url (url optional).
	 */
	public function __construct(array $record) {
		$record = $record + ['url' => ''];
		$this->url = $record['url'];
		$this->status = $record['status'];
		$this->headers = $record['headers'];
		$this->body = $record['body'];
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

	/**
	 * A copy that names the URL that answered.
	 *
	 * @param string $url The URL.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function at(string $url): self {
		return new self(record: ['status' => $this->status, 'headers' => $this->headers, 'body' => $this->body, 'url' => $url]);
	}//end at()

}//end class
