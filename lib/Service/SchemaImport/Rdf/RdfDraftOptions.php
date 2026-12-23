<?php

/**
 * OpenRegister Schema Import — options of the RDF draft: shapes preferred, and a separate shapes graph.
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
use EasyRdf\Graph;

/**
 * The provider settings that steer RdfClassDraft: `preferShapes` (default true) and the
 * parsed `shapesUrl` document, when the provider names one.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDraftOptions {

	/**
	 * Constructor.
	 *
	 * @param bool       $preferShapes Whether a SHACL shape wins over the RDFS reading.
	 * @param Graph|null $shapes       The shapes graph, null to look in the document itself.
	 */
	public function __construct(
		public readonly bool $preferShapes=true,
		public readonly ?Graph $shapes=null,
	) {
	}//end __construct()

}//end class
