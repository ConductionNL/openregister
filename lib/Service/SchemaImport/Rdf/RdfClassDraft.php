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
	 * The SHACL path.
	 *
	 * @var RdfShapeMapper
	 */
	private readonly RdfShapeMapper $shapes;

	/**
	 * The RDFS and OWL path.
	 *
	 * @var RdfsClassMapper
	 */
	private readonly RdfsClassMapper $classes;

	/**
	 * Constructor.
	 *
	 * @param RdfDraftOptions $options preferShapes, the shapesUrl graph and the label languages.
	 */
	public function __construct(
		private readonly RdfDraftOptions $options=new RdfDraftOptions(),
	) {
		$labels        = $this->options->labels;
		$properties  = new RdfShapeProperty(labels: $labels, arraysWhenUnbounded: $this->options->arraysWhenUnbounded);
		$this->shapes = new RdfShapeMapper(properties: $properties, labels: $labels);
		$this->classes = new RdfsClassMapper(labels: $labels, cardinality: $this->options->cardinality());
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
		$rdfs   = $this->rdfs(graph: $graph, classIri: $classIri) + ['required' => []];
		$shaped = null;
		if ($this->options->preferShapes === true) {
			$shaped = $this->shapes->map(graph: $this->options->shapes ?? $graph, classIri: $classIri, vocabulary: $graph);
		}

		if ($shaped !== null) {
			return $shaped + ['parents' => $rdfs['parents']];
		}

		foreach ($this->options->profiles as $profile) {
			$rdfs = $profile->apply(graph: $graph, classIri: $classIri, draft: $rdfs);
		}

		return $rdfs;
	}//end draft()

	/**
	 * The RDFS and OWL draft, with the ancestors' properties when the options ask for them.
	 *
	 * @param Graph  $graph    The parsed document.
	 * @param string $classIri The class IRI.
	 *
	 * @return array<string, mixed> The draft.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function rdfs(Graph $graph, string $classIri): array {
		if ($this->options->includeAncestors === true) {
			return $this->classes->mapWithAncestors(graph: $graph, classIri: $classIri);
		}

		return $this->classes->map(graph: $graph, classIri: $classIri);
	}//end rdfs()

}//end class
