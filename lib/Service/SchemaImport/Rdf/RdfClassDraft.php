<?php

/**
 * OpenRegister Schema Import — chooses the SHACL or the RDFS draft of a class.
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
 * The draft of a class per design.md 6b: the SHACL draft when `preferShapes` is on and a
 * shape is present (in the document, or in the provider's `shapesUrl` graph), else the RDFS
 * and OWL draft. Both carry title, description, properties, required, references, warnings,
 * configuration and parents.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfClassDraft {

	/**
	 * Constructor.
	 *
	 * @param RdfShapeMapper  $shapes  The SHACL path.
	 * @param RdfsClassMapper $classes The RDFS and OWL path.
	 * @param RdfDraftOptions $options preferShapes and the shapesUrl graph.
	 */
	public function __construct(
		private readonly RdfShapeMapper $shapes=new RdfShapeMapper(),
		private readonly RdfsClassMapper $classes=new RdfsClassMapper(),
		private readonly RdfDraftOptions $options=new RdfDraftOptions(),
	) {
	}//end __construct()

	/**
	 * The draft of one class.
	 *
	 * @param Graph  $graph    The parsed document.
	 * @param string $classIri The class IRI.
	 *
	 * @return array<string, mixed> The draft.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function draft(Graph $graph, string $classIri): array {
		$rdfs = $this->classes->map(graph: $graph, classIri: $classIri) + ['required' => []];
		if ($this->options->preferShapes === false) {
			return $rdfs;
		}

		$shaped = $this->shapes->map(graph: $this->options->shapes ?? $graph, classIri: $classIri);
		if ($shaped === null) {
			return $rdfs;
		}

		return $shaped + ['parents' => $rdfs['parents']];
	}//end draft()

}//end class
