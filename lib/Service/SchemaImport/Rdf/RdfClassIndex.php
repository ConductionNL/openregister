<?php

/**
 * OpenRegister Schema Import — lists the classes of an RDF graph for browsing.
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
 * Browse rows of design.md 6b: every `rdfs:Class` and `owl:Class` (blank nodes left out)
 * with id (IRI), label, description, parent and property count, sorted by label. The
 * property count is gathered in one pass over the properties, so a vocabulary the size of
 * schema.org is not scanned once per class. Search matches a label in any language or the
 * IRI's local name, case-insensitively.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfClassIndex {

	/**
	 * The class types listed.
	 *
	 * @var array<int, string>
	 */
	private const CLASS_TYPES = ['rdfs:Class', 'owl:Class'];

	/**
	 * Constructor.
	 *
	 * @param RdfLabels $labels Titles and descriptions in the provider's language order.
	 */
	public function __construct(
		private readonly RdfLabels $labels=new RdfLabels(),
	) {
	}//end __construct()

	/**
	 * The rows that match a search ('' lists every class).
	 *
	 * @param Graph  $graph The parsed document.
	 * @param string $query The search text.
	 *
	 * @return array<int, array<string, mixed>> The rows: id, label, description, parent, propertyCount.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function search(Graph $graph, string $query): array {
		$counts = $this->propertyCounts(graph: $graph);
		$rows   = [];
		foreach ($this->classes(graph: $graph) as $iri => $class) {
			if ($this->matches(class: $class, query: $query) === true) {
				$rows[] = $this->row(class: $class, count: $counts[$iri] ?? 0);
			}
		}

		usort($rows, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));
		return $rows;
	}//end search()

	/**
	 * The named classes of the graph, by IRI.
	 *
	 * @param Graph $graph The graph.
	 *
	 * @return array<string, Resource> The classes.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function classes(Graph $graph): array {
		$classes = [];
		foreach (self::CLASS_TYPES as $type) {
			foreach ($graph->allOfType($type) as $class) {
				if ($class->isBNode() === false) {
					$classes[(string) $class->getUri()] = $class;
				}
			}
		}

		return $classes;
	}//end classes()

	/**
	 * How many properties name each class as their domain, in one pass.
	 *
	 * @param Graph $graph The graph.
	 *
	 * @return array<string, int> Counts by class IRI.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function propertyCounts(Graph $graph): array {
		$counts = [];
		foreach (['rdfs:domain', '<http://schema.org/domainIncludes>', '<https://schema.org/domainIncludes>'] as $predicate) {
			foreach ($graph->resources() as $property) {
				foreach ($property->allResources($predicate) as $domain) {
					$iri          = (string) $domain->getUri();
					$counts[$iri] = ($counts[$iri] ?? 0) + 1;
				}
			}
		}

		return $counts;
	}//end propertyCounts()

	/**
	 * Whether a class matches the search.
	 *
	 * @param Resource $class The class.
	 * @param string   $query The search text.
	 *
	 * @return bool True when the query is empty or found in a label or the local name.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function matches(Resource $class, string $query): bool {
		$query = trim($query);
		if ($query === '') {
			return true;
		}

		$haystack = array_map('strval', $class->allLiterals('rdfs:label'));
		$haystack[] = (new RdfLocalName())->of(iri: (string) $class->getUri());
		return stripos(implode("\n", $haystack), $query) !== false;
	}//end matches()

	/**
	 * One browse row.
	 *
	 * @param Resource $class The class.
	 * @param int      $count Its property count.
	 *
	 * @return array<string, mixed> id, label, description, parent, propertyCount.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function row(Resource $class, int $count): array {
		$iri = (string) $class->getUri();
		return [
			'id' => $iri,
			'label' => $this->labels->title($class) ?? (new RdfLocalName())->of(iri: $iri),
			'description' => (string) $this->labels->description($class),
			'parent' => $this->parentOf(class: $class),
			'propertyCount' => $count,
		];
	}//end row()

	/**
	 * The first named parent of a class that is not a stop class, or null.
	 *
	 * @param Resource $class The class.
	 *
	 * @return string|null The parent IRI.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function parentOf(Resource $class): ?string {
		foreach ($class->allResources('rdfs:subClassOf') as $parent) {
			$iri = (string) $parent->getUri();
			if ($parent->isBNode() === false && in_array($iri, RdfsClassMapper::STOP_CLASSES, true) === false) {
				return $iri;
			}
		}

		return null;
	}//end parentOf()

}//end class
