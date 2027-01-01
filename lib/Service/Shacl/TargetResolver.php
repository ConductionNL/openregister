<?php

/**
 * OpenRegister TargetResolver
 *
 * Reads a shape's targets from the shapes graph and finds its focus nodes in
 * a data graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * SHACL targets (section 2.1.3 of the recommendation), `sh:deactivated` and
 * `sh:severity`.
 *
 * `targets()` compiles what a shape declares into a plain array:
 * `class` (the target classes with every subclass the shapes graph declares
 * through `rdfs:subClassOf`, and the shape itself when it is also an
 * `rdfs:Class`), `node` (RDF/PHP terms), `subjectsOf` and `objectsOf`
 * (predicate IRIs), plus `deactivated` and `severity`. Subclasses are read
 * from the shapes graph only; the data graph gets no entailment (design
 * section 5). `focusNodes()` turns that array into the distinct focus nodes of
 * a data graph; a deactivated shape has none.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.2
 */
final class TargetResolver {

	private const SH = 'http://www.w3.org/ns/shacl#';

	private const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

	private const RDFS = 'http://www.w3.org/2000/01/rdf-schema#';

	/**
	 * The default severity of a shape.
	 */
	public const VIOLATION = self::SH.'Violation';

	/**
	 * Compile the targets of a shape.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<string, mixed> `class`, `node`, `subjectsOf`, `objectsOf`, `deactivated`, `severity`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function targets(Graph $shapes, Resource $shape): array {
		$off = $shapes->get($shape->getUri(), '<'.self::SH.'deactivated>');

		return [
			'class'       => $this->withSubclasses(shapes: $shapes, classes: $this->declaredClasses(shapes: $shapes, shape: $shape)),
			'node'        => array_map(
				static fn (Resource|Literal $node): array => $node->toRdfPhp(),
				$shapes->all($shape->getUri(), '<'.self::SH.'targetNode>')
			),
			'subjectsOf'  => $this->uris(values: $shapes->all($shape->getUri(), '<'.self::SH.'targetSubjectsOf>')),
			'objectsOf'   => $this->uris(values: $shapes->all($shape->getUri(), '<'.self::SH.'targetObjectsOf>')),
			'deactivated' => ($off instanceof Literal && $off->getValue() === true),
			'severity'    => $this->severityOf(shapes: $shapes, shape: $shape),
		];
	}//end targets()

	/**
	 * The classes a shape targets: its sh:targetClass values, plus itself when it is also an rdfs:Class.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<int, string> The class IRIs.
	 */
	private function declaredClasses(Graph $shapes, Resource $shape): array {
		$classes = $this->uris(values: $shapes->all($shape->getUri(), '<'.self::SH.'targetClass>'));
		if (in_array(self::RDFS.'Class', $this->uris(values: $shapes->all($shape->getUri(), '<'.self::RDF_TYPE.'>')), true) === true) {
			$classes[] = $shape->getUri();
		}

		return $classes;
	}//end declaredClasses()

	/**
	 * The severity level a shape declares, violation when it names none.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return string The severity IRI.
	 */
	private function severityOf(Graph $shapes, Resource $shape): string {
		$severity = $shapes->get($shape->getUri(), '<'.self::SH.'severity>');
		if ($severity instanceof Resource) {
			return $severity->getUri();
		}

		return self::VIOLATION;
	}//end severityOf()

	/**
	 * The distinct focus nodes of compiled targets in a data graph.
	 *
	 * @param Graph                $data    The data graph.
	 * @param array<string, mixed> $targets What targets() returned.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function focusNodes(Graph $data, array $targets): array {
		if (($targets['deactivated'] ?? false) === true) {
			return [];
		}

		$nodes = array_merge(
			$this->classAndNodeTargets(data: $data, targets: $targets),
			$this->predicateTargets(data: $data, targets: $targets)
		);

		return $this->distinct(nodes: $nodes);
	}//end focusNodes()

	/**
	 * The focus nodes the class targets and the node targets name, in that order.
	 *
	 * @param Graph                $data    The data graph.
	 * @param array<string, mixed> $targets What targets() returned.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function classAndNodeTargets(Graph $data, array $targets): array {
		$nodes = [];
		foreach ($targets['class'] ?? [] as $class) {
			$nodes = array_merge($nodes, $data->allOfType($class));
		}

		foreach ($targets['node'] ?? [] as $term) {
			$nodes[] = $this->term(data: $data, term: $term);
		}

		return $nodes;
	}//end classAndNodeTargets()

	/**
	 * The focus nodes the subjects-of and objects-of targets reach, in that order.
	 *
	 * @param Graph                $data    The data graph.
	 * @param array<string, mixed> $targets What targets() returned.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function predicateTargets(Graph $data, array $targets): array {
		$nodes = [];
		foreach ($targets['subjectsOf'] ?? [] as $predicate) {
			$nodes = array_merge($nodes, $data->resourcesMatching($predicate));
		}

		foreach ($targets['objectsOf'] ?? [] as $predicate) {
			$nodes = array_merge($nodes, $this->objectsOf(data: $data, predicate: $predicate));
		}

		return $nodes;
	}//end predicateTargets()

	/**
	 * Every object of a predicate in the data graph.
	 *
	 * @param Graph  $data      The data graph.
	 * @param string $predicate The predicate IRI.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function objectsOf(Graph $data, string $predicate): array {
		$objects = [];
		foreach ($data->resourcesMatching($predicate) as $subject) {
			$objects = array_merge($objects, $data->all($subject->getUri(), '<'.$predicate.'>'));
		}

		return $objects;
	}//end objectsOf()

	/**
	 * The classes with every class the shapes graph declares a subclass of them.
	 *
	 * @param Graph              $shapes  The shapes graph.
	 * @param array<int, string> $classes The target classes.
	 *
	 * @return array<int, string> Distinct, the given classes first.
	 */
	private function withSubclasses(Graph $shapes, array $classes): array {
		$found    = array_values(array_unique($classes));
		$frontier = $found;
		while ($frontier !== []) {
			$next = [];
			foreach ($frontier as $class) {
				$subclasses = $this->uris(values: $shapes->all($class, '^<'.self::RDFS.'subClassOf>'));
				$next       = array_merge($next, array_diff($subclasses, $found, $next));
			}

			$found    = array_merge($found, $next);
			$frontier = $next;
		}

		return $found;
	}//end withSubclasses()

	/**
	 * The IRIs among a list of terms.
	 *
	 * @param array<int, Resource|Literal> $values The terms.
	 *
	 * @return array<int, string>
	 */
	private function uris(array $values): array {
		$uris = [];
		foreach ($values as $value) {
			if ($value instanceof Resource && $value->isBNode() === false) {
				$uris[] = $value->getUri();
			}
		}

		return $uris;
	}//end uris()

	/**
	 * An RDF/PHP term as a node of the data graph.
	 *
	 * @param Graph                 $data The data graph.
	 * @param array<string, string> $term `type`, `value`, and `lang` or `datatype` for a literal.
	 *
	 * @return Resource|Literal
	 */
	private function term(Graph $data, array $term): Resource|Literal {
		if (($term['type'] ?? '') === 'literal') {
			return new Literal($term['value'], ($term['lang'] ?? null), ($term['datatype'] ?? null));
		}

		return $data->resource($term['value']);
	}//end term()

	/**
	 * The nodes without repeats, in first-seen order.
	 *
	 * @param array<int, Resource|Literal> $nodes The nodes.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function distinct(array $nodes): array {
		$kept = [];
		foreach ($nodes as $node) {
			$kept[json_encode($node->toRdfPhp())] ??= $node;
		}

		return array_values($kept);
	}//end distinct()
}//end class
