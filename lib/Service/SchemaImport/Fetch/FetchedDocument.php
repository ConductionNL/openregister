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

/**
 * The body and validators of a fetched document, live or revalidated.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FetchedDocument {

	/**
	 * Constructor.
	 *
	 * @param string $url The URL the body came from (after redirects).
	 * @param string $body The body.
	 * @param string|null $contentType The content type.
	 * @param string|null $etag The ETag.
	 * @param string|null $lastModified The Last-Modified header.
	 * @param string $source How it was answered: live, revalidated (a 304) or cache (browse only).
	 */
	public function __construct(
		public readonly string $url,
		public readonly string $body,
		public readonly ?string $contentType,
		public readonly ?string $etag,
		public readonly ?string $lastModified,
		public readonly string $source,
	) {
	}//end __construct()

}//end class
