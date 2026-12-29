<?php

/**
 * OpenRegister Schema Import — a fetched schema document.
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

use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * The body and validators of a fetched document, live or revalidated.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FetchedDocument {

	/**
	 * The URL the body came from (after redirects).
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * The body.
	 *
	 * @var string
	 */
	public readonly string $body;

	/**
	 * The content type.
	 *
	 * @var string|null
	 */
	public readonly ?string $contentType;

	/**
	 * The ETag.
	 *
	 * @var string|null
	 */
	public readonly ?string $etag;

	/**
	 * The Last-Modified header.
	 *
	 * @var string|null
	 */
	public readonly ?string $lastModified;

	/**
	 * How it was answered: live, revalidated (a 304) or cache (browse only).
	 *
	 * @var string
	 */
	public readonly string $source;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: url, body, contentType, etag, lastModified, source.
	 */
	public function __construct(array $record) {
		$this->url = $record['url'];
		$this->body = $record['body'];
		$this->contentType = $record['contentType'];
		$this->etag = $record['etag'];
		$this->lastModified = $record['lastModified'];
		$this->source = $record['source'];
	}//end __construct()

	/**
	 * The document's own version: its ETag or Last-Modified, else a content hash.
	 *
	 * @return UpstreamVersion The version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function version(): UpstreamVersion {
		$version = ($this->etag ?? $this->lastModified ?? substr(hash('sha256', $this->body), 0, 12));
		return new UpstreamVersion(
			record: [
				'version' => trim($version, '"'),
				'url' => $this->url,
				'etag' => $this->etag,
				'fetchedAt' => gmdate('c'),
			]
		);
	}//end version()

}//end class
