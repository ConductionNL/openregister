<?php

/**
 * OpenRegister Schema Import — a JSON-LD document loader that loads nothing remote.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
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

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use ML\JsonLD\DocumentLoaderInterface;
use ML\JsonLD\Exception\JsonLdException;
use ML\JsonLD\RemoteDocument;

/**
 * Refuses every remote document, so a JSON-LD `@context` URL is never fetched.
 *
 * The library's default loader reads URLs and local paths with file_get_contents(),
 * which would bypass SafeFetchUrl. Imported documents must carry their context inline.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class InlineJsonLdLoader implements DocumentLoaderInterface {

	/**
	 * Refuses the document.
	 *
	 * @param string $url The URL or path the document names.
	 *
	 * @return RemoteDocument Never returned.
	 *
	 * @throws JsonLdException Always.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	#[\Override]
	public function loadDocument($url): RemoteDocument {
		throw new JsonLdException(
			JsonLdException::LOADING_REMOTE_CONTEXT_FAILED,
			sprintf('The remote JSON-LD context "%s" is not loaded; put the context in the document.', $url)
		);
	}//end loadDocument()

}//end class
