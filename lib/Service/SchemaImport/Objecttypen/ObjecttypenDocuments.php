<?php

/**
 * OpenRegister Schema Import — ObjecttypenDocuments.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Objecttypen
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

namespace OCA\OpenRegister\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;

/**
 * Runs an objecttype version's `jsonSchema` through the reference resolver.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
class ObjecttypenDocuments {

	/**
	 * Constructor.
	 *
	 * @param RefResolver       $resolver The reference resolver.
	 * @param BoundSchemaLookup $bound    Finds local schemas already imported from a URL.
	 */
	public function __construct(
		private readonly RefResolver $resolver,
		private readonly BoundSchemaLookup $bound
	) {
	}//end __construct()

	/**
	 * Resolve the references of a document.
	 *
	 * @param SchemaProvider $provider The provider the document came from.
	 * @param RefDocument    $document The JSON Schema and the URL it is at.
	 *
	 * @return RefResolution The properties, references and warnings.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function resolve(SchemaProvider $provider, RefDocument $document): RefResolution {
		return $this->resolver->resolve(document: $document, context: new RefContext(provider: $provider, bound: $this->bound));
	}//end resolve()

}//end class
