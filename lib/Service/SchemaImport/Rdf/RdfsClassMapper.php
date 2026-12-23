<?php

/**
 * OpenRegister Schema Import — maps an RDFS or OWL class to a schema draft.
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
 * The RDFS and OWL path of design.md 6b: a class's properties are the rdf:Property,
 * owl:DatatypeProperty and owl:ObjectProperty subjects whose rdfs:domain or
 * schema:domainIncludes names it. A datatype range maps through XsdDatatypeMap, a class
 * range becomes a reference for the plan, and rdfs:subClassOf parents are listed for allOf.
 * Nothing is required and every property is single-valued (RDFS has no cardinality).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfsClassMapper {

	/**
	 * Parents the import never follows unless the user asks for them.
	 *
	 * @var array<int, string>
	 */
	public const STOP_CLASSES = [
		'http://www.w3.org/2002/07/owl#Thing',
		'http://www.w3.org/2000/01/rdf-schema#Resource',
		'https://schema.org/Thing',
		'http://schema.org/Thing',
	];

	/**
	 * The property types the path reads.
	 *
	 * @var array<int, string>
	 */
	private const PROPERTY_TYPES = ['rdf:Property', 'owl:DatatypeProperty', 'owl:ObjectProperty'];

	/**
	 * Constructor.
	 *
	 * @param XsdDatatypeMap $datatypes The XSD table.
	 * @param RdfLabels      $labels    Titles and descriptions in the provider's language order.
	 */
	public function __construct(
		private readonly XsdDatatypeMap $datatypes=new XsdDatatypeMap(),
		private readonly RdfLabels $labels=new RdfLabels(),
	) {
	}//end __construct()

	/**
	 * The draft of one class.
	 *
	 * @param Graph  $graph    The parsed document.
	 * @param string $classIri The class IRI.
	 *
	 * @return array<string, mixed> The draft: title, description, properties (by name), references (the plan's list),
	 *                              parents (IRIs for allOf), warnings and configuration (x-rdf-class).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function map(Graph $graph, string $classIri): array {
		$class = $graph->resource($classIri);
		$draft = ['properties' => [], 'references' => [], 'warnings' => []];
		foreach ($this->propertiesOf(graph: $graph, class: $class) as $property) {
			$draft = $this->addProperty(draft: $draft, property: $property);
		}

		return [
			'title' => (string) ($this->labels->title($class) ?? $this->localName(iri: $classIri)),
			'description' => (string) $this->labels->description($class),
			'parents' => $this->parentsOf(class: $class),
			'configuration' => $this->markers(classIri: $classIri),
		] + $draft;
	}//end map()

	/**
	 * The property resources whose domain names the class, each once, in IRI order.
	 *
	 * @param Graph    $graph The graph.
	 * @param Resource $class The class.
	 *
	 * @return array<string, Resource> The properties by IRI.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function propertiesOf(Graph $graph, Resource $class): array {
		$found = [];
		foreach (['rdfs:domain', 'http://schema.org/domainIncludes', 'https://schema.org/domainIncludes'] as $predicate) {
			foreach ($graph->resourcesMatching($predicate, $class) as $property) {
				if ($this->isProperty(resource: $property) === true) {
					$found[(string) $property->getUri()] = $property;
				}
			}
		}

		ksort($found);
		return $found;
	}//end propertiesOf()

	/**
	 * Whether a resource is typed as one of the property types and not superseded (schema:supersededBy).
	 *
	 * @param Resource $resource The resource.
	 *
	 * @return bool True for a property.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function isProperty(Resource $resource): bool {
		if ($resource->get('<http://schema.org/supersededBy>') !== null || $resource->get('<https://schema.org/supersededBy>') !== null) {
			return false;
		}

		foreach (self::PROPERTY_TYPES as $type) {
			if ($resource->isA($type) === true) {
				return true;
			}
		}

		return false;
	}//end isProperty()

	/**
	 * The configuration markers: x-rdf-class always, x-schema-org as a schema: CURIE for a schema.org class.
	 *
	 * @param string $classIri The class IRI.
	 *
	 * @return array<string, string> The markers.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function markers(string $classIri): array {
		$markers = ['x-rdf-class' => $classIri];
		if (preg_match('~^https?://schema\.org/([A-Za-z0-9]+)$~', $classIri, $match) === 1) {
			$markers['x-schema-org'] = 'schema:'.$match[1];
		}

		return $markers;
	}//end markers()

	/**
	 * Adds one property to the draft: a datatype property, or a reference for a class range.
	 *
	 * @param array<string, array<mixed>> $draft    properties, references and warnings so far.
	 * @param Resource                    $property The property resource.
	 *
	 * @return array<string, array<mixed>> The draft with the property.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function addProperty(array $draft, Resource $property): array {
		$name  = $this->localName(iri: (string) $property->getUri());
		$typed = (new RdfRangeType(datatypes: $this->datatypes))->of(property: $property);
		foreach ($typed['warnings'] as $message) {
			$draft['warnings'][] = ['path' => 'properties.'.$name, 'message' => $message];
		}

		if ($typed['class'] !== null) {
			$draft['references'][] = $this->reference(name: $name, classIri: $typed['class']);
			return $draft;
		}

		$draft['properties'][$name] = $typed['schema'] + $this->headings(property: $property);
		return $draft;
	}//end addProperty()

	/**
	 * The reference-list entry for a class range, suggested imported.
	 *
	 * @param string $name     The property name.
	 * @param string $classIri The range class IRI.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function reference(string $name, string $classIri): array {
		return [
			'property' => $name,
			'array' => false,
			'ref' => $classIri,
			'resolvedUrl' => $classIri,
			'title' => $this->localName(iri: $classIri),
			'suggested' => 'imported',
		];
	}//end reference()

	/**
	 * Title and description of a property, when the document has them.
	 *
	 * @param Resource $property The property.
	 *
	 * @return array<string, string> title and description, each only when present.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function headings(Resource $property): array {
		return array_filter(
			['title' => $this->labels->title($property), 'description' => $this->labels->description($property)],
			static fn (?string $value): bool => $value !== null && $value !== ''
		);
	}//end headings()

	/**
	 * The rdfs:subClassOf parents, without the stop classes.
	 *
	 * @param Resource $class The class.
	 *
	 * @return array<int, string> The parent IRIs, sorted.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function parentsOf(Resource $class): array {
		$parents = [];
		foreach ($class->allResources('rdfs:subClassOf') as $parent) {
			$iri = (string) $parent->getUri();
			if ($parent->isBNode() === false && in_array($iri, self::STOP_CLASSES, true) === false) {
				$parents[] = $iri;
			}
		}

		sort($parents);
		return $parents;
	}//end parentsOf()

	/**
	 * The property name an IRI gives (RdfLocalName).
	 *
	 * @param string $iri The IRI.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function localName(string $iri): string {
		return (new RdfLocalName())->of(iri: $iri);
	}//end localName()

}//end class
