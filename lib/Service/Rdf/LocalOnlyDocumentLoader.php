<?php

/**
 * OpenRegister local-only JSON-LD document loader
 *
 * Serves this instance's own JSON-LD contexts from memory and refuses every other URL.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rdf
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

namespace OCA\OpenRegister\Service\Rdf;


use ML\JsonLD\DocumentLoaderInterface;
use ML\JsonLD\RemoteDocument;

/**
 * The only document loader the app installs on the JSON-LD processor (design section 4.3, step 2).
 *
 * The sweetrdf/json-ld 1.5 processor takes it through the `documentLoader` option of JsonLD::toRdf() (and every other
 * JsonLD entry point); it is consulted for each context URL that is not inlined.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-rdf-support-must-run-without-a-sidecar
 */
class LocalOnlyDocumentLoader implements DocumentLoaderInterface {

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $contexts Own context URL to its context document.
	 */
	public function __construct(private readonly array $contexts) {
	}//end __construct()

	/**
	 * The own context document for a URL.
	 *
	 * @param string $url The context URL.
	 *
	 * @return RemoteDocument The context.
	 *
	 * @throws RdfRemoteContextRefused For any URL that is not an own context.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-rdf-support-must-run-without-a-sidecar
	 */
	#[\Override]
	public function loadDocument($url): RemoteDocument {
		if (array_key_exists($url, $this->contexts) === false) {
			throw new RdfRemoteContextRefused(url: (string) $url);
		}

		$document = json_decode((string) json_encode($this->contexts[$url]));
		return new RemoteDocument($url, $document, 'application/ld+json');
	}//end loadDocument()
}//end class
