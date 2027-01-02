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
	 * Every property is single-valued.
	 *
	 * @var string
	 */
	public const CARDINALITY_SINGLE = 'single';

	/**
	 * A property without owl:FunctionalProperty is an array.
	 *
	 * @var string
	 */
	public const CARDINALITY_MANY = 'many';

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
	 * The XSD table.
	 *
	 * @var XsdDatatypeMap
	 */
	private readonly XsdDatatypeMap $datatypes;

	/**
	 * Constructor.
	 *
	 * @param RdfLabels $labels      Titles and descriptions in the provider's language order.
	 * @param string    $cardinality CARDINALITY_MANY makes a property without owl:FunctionalProperty an array.
	 */
	public function __construct(
		private readonly RdfLabels $labels=new RdfLabels(),
		private readonly string $cardinality=self::CARDINALITY_SINGLE,
	) {
		$this->datatypes = new XsdDatatypeMap();
	}//end __construct()

	/**
	 * The draft of one class.
	 *
	 * @param Graph  $graph    The parsed document.
	 * @param string $classIri The class IRI.
	 *
	 * @return array<string, mixed> The draft: title, description, properties (by name), references (the plan's list),
	 *                              parents (IRIs for allOf), warnings, configuration (markers) and jsonld.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function map(Graph $graph, string $classIri): array {
		$class = $graph->resource($classIri);
		return $this->draftOf(class: $class, domains: [$class]);
	}//end map()

	/**
	 * The draft of one class with the properties of its ancestors too ("include ancestors").
	 *
	 * @param Graph  $graph    The parsed document.
	 * @param string $classIri The class IRI.
	 *
	 * @return array<string, mixed> The draft, as map() gives it.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function mapWithAncestors(Graph $graph, string $classIri): array {
		$class = $graph->resource($classIri);
		return $this->draftOf(class: $class, domains: array_merge([$class], $this->ancestorsOf(class: $class)));
	}//end mapWithAncestors()

	/**
	 * The draft of a class whose properties are those of the given domain classes.
	 *
	 * @param Resource             $class   The class.
	 * @param array<int, Resource> $domains The class and, with ancestors, its ancestors.
	 *
	 * @return array<string, mixed> The draft.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function draftOf(Resource $class, array $domains): array {
		$iri   = (string) $class->getUri();
		$draft      = ['properties' => [], 'references' => [], 'warnings' => []];
		$properties = $this->propertiesOf(graph: $class->getGraph(), domains: $domains);
		foreach ($properties as $property) {
			$draft = $this->addProperty(draft: $draft, property: $property);
		}

		return [
			'title' => (string) ($this->labels->title($class) ?? $this->localName(iri: $iri)),
			'description' => (string) $this->labels->description($class),
			'parents' => $this->parentsOf(class: $class),
			'configuration' => $this->markers(classIri: $iri),
			'jsonld' => $this->jsonLd(classIri: $iri, properties: $properties),
		] + $draft;
	}//end draftOf()

	/**
	 * The JSON-LD context SchemaOrgImporter writes: @vocab (the class's namespace), type and the term map.
	 *
	 * @param string                  $classIri   The class IRI.
	 * @param array<string, Resource> $properties The properties by IRI.
	 *
	 * @return array<string, mixed> The context.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function jsonLd(string $classIri, array $properties): array {
		$terms = [];
		foreach (array_keys($properties) as $propertyIri) {
			$terms[$this->localName(iri: $propertyIri)] = $propertyIri;
		}

		$vocab = (string) preg_replace('~[^#/]*$~', '', $classIri);
		return ['@vocab' => $vocab, 'type' => $classIri, 'properties' => $terms];
	}//end jsonLd()

	/**
	 * Every ancestor through rdfs:subClassOf (named, not a stop class), ten levels at most, each once.
	 *
	 * @param Resource $class The class.
	 *
	 * @return array<int, Resource> The ancestors.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function ancestorsOf(Resource $class): array {
		$found = [];
		$level = [$class];
		for ($depth = 0; $depth < 10 && $level !== []; $depth++) {
			$next = [];
			foreach ($level as $node) {
				foreach ($this->parentsOf(class: $node) as $parentIri) {
					$next[$parentIri] = $node->getGraph()->resource($parentIri);
				}
			}

			$level = array_values(array_diff_key($next, $found));
			$found = $found + $next;
		}

		return array_values($found);
	}//end ancestorsOf()

	/**
	 * The property resources whose domain names one of the classes, each once, in IRI order.
	 *
	 * @param Graph                $graph   The graph.
	 * @param array<int, Resource> $domains The classes.
	 *
	 * @return array<string, Resource> The properties by IRI.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function propertiesOf(Graph $graph, array $domains): array {
		$found = [];
		foreach ($domains as $domain) {
			foreach (['rdfs:domain', 'http://schema.org/domainIncludes', 'https://schema.org/domainIncludes'] as $predicate) {
				foreach ($graph->resourcesMatching($predicate, $domain) as $property) {
					$found[(string) $property->getUri()] = $property;
				}
			}
		}

		$found = array_filter($found, fn (Resource $property): bool => $this->isProperty(resource: $property));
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
		$notes = array_map(static fn (string $message): array => ['path' => 'properties.'.$name, 'message' => $message], $typed['warnings']);
		$draft['warnings'] = array_merge($draft['warnings'], $notes);

		$many = $this->isMany(property: $property);
		if ($typed['class'] !== null) {
			$reference          = $this->reference(name: $name, classIri: $typed['class']);
			$reference['array'] = $many;
			$draft['references'][] = $reference;
			return $draft;
		}

		$draft['properties'][$name] = $this->wrapped(schema: $typed['schema'], many: $many) + $this->headings(property: $property);
		return $draft;
	}//end addProperty()

	/**
	 * The schema as an array of itself when the property is multi-valued.
	 *
	 * @param array<string, mixed> $schema The datatype schema.
	 * @param bool                 $many   Whether the property is multi-valued.
	 *
	 * @return array<string, mixed> The schema.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function wrapped(array $schema, bool $many): array {
		if ($many === false) {
			return $schema;
		}

		return ['type' => 'array', 'items' => $schema];
	}//end wrapped()

	/**
	 * Whether the property is multi-valued: the provider sets arraysWhenUnbounded and it is no owl:FunctionalProperty.
	 *
	 * @param Resource $property The property.
	 *
	 * @return bool True when the property becomes an array.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function isMany(Resource $property): bool {
		return $this->cardinality === self::CARDINALITY_MANY && $property->isA('owl:FunctionalProperty') === false;
	}//end isMany()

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
