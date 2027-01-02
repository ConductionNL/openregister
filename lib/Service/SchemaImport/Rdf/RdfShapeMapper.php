<?php

/**
 * OpenRegister Schema Import — maps the SHACL node shape of a class to a schema draft.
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
use EasyRdf\Resource;

/**
 * The SHACL path of design.md 6b. A shape is present for a class when an `sh:NodeShape`
 * has the class as `sh:targetClass`, or the class IRI is itself a node shape. Its property
 * shapes become properties (RdfShapeProperty); `sh:minCount` >= 1 fills `required`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfShapeMapper {

	/**
	 * Constructor.
	 *
	 * @param RdfShapeProperty $properties The property-shape mapping.
	 * @param RdfLabels        $labels     Titles and descriptions in the provider's language order.
	 */
	public function __construct(
		private readonly RdfShapeProperty $properties=new RdfShapeProperty(),
		private readonly RdfLabels $labels=new RdfLabels(),
	) {
	}//end __construct()

	/**
	 * The node shape for a class, or null when the graph has none.
	 *
	 * @param Graph  $graph    The graph (the document, or its shapesUrl graph).
	 * @param string $classIri The class IRI.
	 *
	 * @return Resource|null The shape.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function shapeFor(Graph $graph, string $classIri): ?Resource {
		$class = $graph->resource($classIri);
		if ($class->isA(RdfShapeProperty::SH.'NodeShape') === true) {
			return $class;
		}

		foreach ($graph->resourcesMatching(RdfShapeProperty::SH.'targetClass', $class) as $shape) {
			return $shape;
		}

		return null;
	}//end shapeFor()

	/**
	 * The draft from a class's shape, or null without one or when the shape has no properties.
	 *
	 * @param Graph      $graph      The graph holding the shape.
	 * @param string     $classIri   The class IRI.
	 * @param Graph|null $vocabulary The graph that describes the class itself, when it is not the shape graph.
	 *
	 * @return array<string, mixed>|null The draft: title, description, properties, required, references,
	 *                                   warnings and configuration (x-rdf-class).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function map(Graph $graph, string $classIri, ?Graph $vocabulary=null): ?array {
		$shape = $this->shapeFor(graph: $graph, classIri: $classIri);
		if ($shape === null || $shape->allResources('<'.RdfShapeProperty::SH.'property>') === []) {
			return null;
		}

		$draft = ['properties' => [], 'required' => [], 'references' => [], 'warnings' => [], 'terms' => []];
		foreach ($shape->allResources('<'.RdfShapeProperty::SH.'property>') as $propertyShape) {
			$draft = $this->add(draft: $draft, mapped: $this->properties->of(shape: $propertyShape));
		}

		$vocab = (string) preg_replace('~[^#/]*$~', '', $classIri);
		$draft['jsonld'] = ['@vocab' => $vocab, 'type' => $classIri, 'properties' => $draft['terms']];
		unset($draft['terms']);

		return $this->heading(class: ($vocabulary ?? $graph)->resource($classIri), shape: $shape) + $draft;
	}//end map()

	/**
	 * Adds one mapped property shape to the draft.
	 *
	 * @param array<string, array<mixed>> $draft  The draft so far.
	 * @param array<string, mixed>|null   $mapped The mapped property, null for a complex path.
	 *
	 * @return array<string, array<mixed>> The draft.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function add(array $draft, ?array $mapped): array {
		if ($mapped === null) {
			$draft['warnings'][] = ['path' => 'properties', 'message' => 'A property shape with a complex sh:path was left out.'];
			return $draft;
		}

		$name  = $mapped['name'];
		$draft = $this->withNotes(draft: $draft, mapped: $mapped);
		$draft['terms'][$name] = $mapped['iri'];
		if ($mapped['class'] !== null) {
			$draft['references'][] = $this->reference(mapped: $mapped);
			return $draft;
		}

		$draft['properties'][$name] = $mapped['schema'];
		return $draft;
	}//end add()

	/**
	 * The draft with a mapped property's warnings (under its path) and its required flag.
	 *
	 * @param array<string, array<mixed>> $draft  The draft so far.
	 * @param array<string, mixed>        $mapped The mapped property.
	 *
	 * @return array<string, array<mixed>> The draft.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function withNotes(array $draft, array $mapped): array {
		foreach ($mapped['warnings'] as $message) {
			$draft['warnings'][] = ['path' => 'properties.'.$mapped['name'], 'message' => $message];
		}

		if ($mapped['required'] === true) {
			$draft['required'][] = $mapped['name'];
		}

		return $draft;
	}//end withNotes()

	/**
	 * The reference-list entry of a property shape that points at a class.
	 *
	 * @param array<string, mixed> $mapped The mapped property.
	 *
	 * @return array<string, mixed> The entry, suggested imported.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function reference(array $mapped): array {
		return [
			'property' => $mapped['name'],
			'array' => $mapped['array'],
			'ref' => $mapped['class'],
			'resolvedUrl' => $mapped['class'],
			'title' => (new RdfLocalName())->of(iri: $mapped['class']),
			'suggested' => 'imported',
		];
	}//end reference()

	/**
	 * Title, description and marker: the class's labels first, then the shape's, then the IRI.
	 *
	 * @param Resource $class The class.
	 * @param Resource $shape Its node shape.
	 *
	 * @return array<string, mixed> title, description and configuration.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function heading(Resource $class, Resource $shape): array {
		$iri = (string) $class->getUri();
		return [
			'title' => (string) ($this->labels->title($class) ?? $this->labels->title($shape) ?? (new RdfLocalName())->of(iri: $iri)),
			'description' => (string) ($this->labels->description($class) ?? $this->labels->description($shape)),
			'configuration' => ['x-rdf-class' => $iri],
		];
	}//end heading()

}//end class
