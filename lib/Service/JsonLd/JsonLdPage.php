<?php

/**
 * OpenRegister JSON-LD page
 *
 * The register and schema one JSON-LD document belongs to, together with the
 * document IRIs of every object its relations name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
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

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * A target and the related document IRIs its nodes render relations with.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
final readonly class JsonLdPage {

	/**
	 * Bundle the pair.
	 *
	 * @param JsonLdTarget          $target      The objects' register and schema.
	 * @param array<string, string> $relatedIris Document IRI by the UUID of each object the page's relations name.
	 */
	public function __construct(
		public JsonLdTarget $target,
		public array $relatedIris,
	) {
	}//end __construct()
}//end class
