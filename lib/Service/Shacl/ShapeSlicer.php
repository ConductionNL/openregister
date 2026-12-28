<?php

/**
 * ShapeSlicer: the part of a shapes document that applies to one class.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Parser\RdfPhp;
use EasyRdf\RdfNamespace;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;

/**
 * Cuts the slice a schema stores out of a whole shapes document: the shapes
 * that target the schema's class (by `sh:targetClass`, `sh:targetNode`, or an
 * implicit class target), and every shape reachable from them through
 * `sh:property`, `sh:node`, `sh:and`, `sh:or`, `sh:xone`, `sh:not` and
 * `sh:qualifiedValueShape`. A reached subject brings its blank-node structure
 * along (lists, `sh:in`, path expressions), so the slice parses on its own.
 *
 * A GGM shapes file is several MB; the slice of one class is tens of KB, and
 * only the slice is kept in the schema (design 3.2).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapeSlicer
{

	private const SH = 'http://www.w3.org/ns/shacl#';

	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The predicates whose object is one shape.
	 */
	private const SHAPE_LINKS = ['property', 'node', 'not', 'qualifiedValueShape'];

	/**
	 * The predicates whose object is a list of shapes.
	 */
	private const SHAPE_LISTS = ['and', 'or', 'xone'];

	/**
	 * The classes that, together with a shape type, make a shape its own class target.
	 *
	 * Only rdfs:Class, as SHACL 2.1.3.3 and the engine's TargetResolver read it: an
	 * owl:Class alone would be kept here as a root while the engine never targets it,
	 * so writes would pass unchecked.
	 */
	private const CLASS_TYPES = ['http://www.w3.org/2000/01/rdf-schema#Class'];

	/**
	 * How many of the targets found are named in a `shapes_no_target` refusal.
	 */
	private const TARGETS_REPORTED = 20;

	/**
	 * The slice of the shapes graph for one class.
	 *
	 * @param Graph  $shapes   The whole shapes document.
	 * @param string $classIri The schema's class IRI.
	 *
	 * @return array{body: string, shapeCount: int, targetIris: list<string>} The slice as Turtle.
	 *
	 * @throws ShaclConfigurationException `shapes_no_target` when no shape targets the class.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EasyRdf keeps its prefixes in a static registry.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function slice(Graph $shapes, string $classIri): array {
		$triples = $shapes->toRdfPhp();
		$roots   = $this->roots(triples: $triples, classIri: $classIri);
		if ($roots === []) {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_no_target',
				message: 'No shape in the document targets '.$classIri.'.',
				detail: ['classIri' => $classIri, 'targetsFound' => $this->targetsFound(triples: $triples)]
			);
		}

		$reached  = $this->reachableShapes(triples: $triples, roots: $roots);
		$subjects = $this->withStructure(triples: $triples, subjects: $reached);

		// EasyRdf knows no `sh:` prefix; without it the Turtle reads `ns0:property`.
		if (RdfNamespace::get(prefix: 'sh') === null) {
			RdfNamespace::set(prefix: 'sh', long: self::SH);
		}

		$slice = new Graph();
		(new RdfPhp())->parse($slice, array_intersect_key($triples, array_flip($subjects)), 'php', '');

		return [
			'body' => $slice->serialise(format: 'turtle'),
			'shapeCount' => count($reached),
			'targetIris' => [$classIri],
		];
	}//end slice()

	/**
	 * The subjects that target the class.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples  The graph as RDF/PHP.
	 * @param string                                                     $classIri The class IRI.
	 *
	 * @return list<string> The root shape subjects.
	 */
	private function roots(array $triples, string $classIri): array {
		$roots = [];
		foreach ($triples as $subject => $predicates) {
			if ($this->hasObject(predicates: $predicates, predicate: self::SH.'targetClass', value: $classIri) === true
				|| $this->hasObject(predicates: $predicates, predicate: self::SH.'targetNode', value: $classIri) === true
				|| ($subject === $classIri && $this->isImplicitClassTarget(predicates: $predicates) === true)
			) {
				$roots[] = (string) $subject;
			}
		}

		return $roots;
	}//end roots()

	/**
	 * Whether a subject is both a shape and a class (SHACL 2.1.3.3).
	 *
	 * @param array<string, list<array<string, string>>> $predicates The subject's predicates.
	 *
	 * @return bool True for an implicit class target.
	 */
	private function isImplicitClassTarget(array $predicates): bool {
		$isShape = $this->hasObject(predicates: $predicates, predicate: self::RDF.'type', value: self::SH.'NodeShape')
			|| $this->hasObject(predicates: $predicates, predicate: self::RDF.'type', value: self::SH.'PropertyShape');
		if ($isShape === false) {
			return false;
		}

		foreach (self::CLASS_TYPES as $type) {
			if ($this->hasObject(predicates: $predicates, predicate: self::RDF.'type', value: $type) === true) {
				return true;
			}
		}

		return false;
	}//end isImplicitClassTarget()

	/**
	 * Whether a subject carries a predicate with a given IRI or blank node value.
	 *
	 * @param array<string, list<array<string, string>>> $predicates The subject's predicates.
	 * @param string                                     $predicate  The predicate IRI.
	 * @param string                                     $value      The object.
	 *
	 * @return bool True when present.
	 */
	private function hasObject(array $predicates, string $predicate, string $value): bool {
		foreach (($predicates[$predicate] ?? []) as $object) {
			if ($object['type'] !== 'literal' && $object['value'] === $value) {
				return true;
			}
		}

		return false;
	}//end hasObject()

	/**
	 * Every shape reachable from the roots, in the order reached.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples The graph as RDF/PHP.
	 * @param list<string>                                               $roots   The root shapes.
	 *
	 * @return list<string> The reached shape subjects, roots first.
	 */
	private function reachableShapes(array $triples, array $roots): array {
		$reached = [];
		$queue   = $roots;
		while ($queue !== []) {
			$shape = array_shift($queue);
			if (isset($reached[$shape]) === true) {
				continue;
			}

			$reached[$shape] = true;
			$queue = array_merge($queue, $this->linkedShapes(triples: $triples, shape: $shape));
		}

		return array_keys($reached);
	}//end reachableShapes()

	/**
	 * The shapes one shape points at.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples The graph as RDF/PHP.
	 * @param string                                                     $shape   The shape.
	 *
	 * @return list<string> The linked shapes.
	 */
	private function linkedShapes(array $triples, string $shape): array {
		$predicates = ($triples[$shape] ?? []);
		$linked     = [];
		foreach (self::SHAPE_LINKS as $link) {
			foreach (($predicates[self::SH.$link] ?? []) as $object) {
				if ($object['type'] !== 'literal') {
					$linked[] = $object['value'];
				}
			}
		}

		foreach (self::SHAPE_LISTS as $link) {
			foreach (($predicates[self::SH.$link] ?? []) as $object) {
				$linked = array_merge($linked, $this->listMembers(triples: $triples, head: $object));
			}
		}

		return $linked;
	}//end linkedShapes()

	/**
	 * The IRI and blank node members of an RDF list.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples The graph as RDF/PHP.
	 * @param array<string, string>                                      $head    The list's head.
	 *
	 * @return list<string> The members.
	 */
	private function listMembers(array $triples, array $head): array {
		$members = [];
		$seen    = [];
		$node    = $head;
		while ($node['type'] !== 'literal' && $node['value'] !== self::RDF.'nil' && isset($seen[$node['value']]) === false) {
			$seen[$node['value']] = true;
			$cell  = ($triples[$node['value']] ?? []);
			$first = ($cell[self::RDF.'first'][0] ?? null);
			if ($first !== null && $first['type'] !== 'literal') {
				$members[] = $first['value'];
			}

			$rest = ($cell[self::RDF.'rest'][0] ?? null);
			if ($rest === null) {
				break;
			}

			$node = $rest;
		}

		return $members;
	}//end listMembers()

	/**
	 * The reached shapes plus the blank nodes their triples lead to.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples  The graph as RDF/PHP.
	 * @param list<string>                                               $subjects The reached shapes.
	 *
	 * @return list<string> Every subject the slice keeps.
	 */
	private function withStructure(array $triples, array $subjects): array {
		$kept  = [];
		$queue = $subjects;
		while ($queue !== []) {
			$subject = array_shift($queue);
			if (isset($kept[$subject]) === true || isset($triples[$subject]) === false) {
				continue;
			}

			$kept[$subject] = true;
			foreach ($triples[$subject] as $objects) {
				foreach ($objects as $object) {
					if ($object['type'] === 'bnode') {
						$queue[] = $object['value'];
					}
				}
			}
		}

		return array_keys($kept);
	}//end withStructure()

	/**
	 * What the document does target, for the refusal.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples The graph as RDF/PHP.
	 *
	 * @return list<string> Up to 20 target IRIs.
	 */
	private function targetsFound(array $triples): array {
		$found = [];
		foreach ($triples as $subject => $predicates) {
			foreach (['targetClass', 'targetNode'] as $target) {
				foreach (($predicates[self::SH.$target] ?? []) as $object) {
					if ($object['type'] === 'uri') {
						$found[$object['value']] = true;
					}
				}
			}

			if ($this->isImplicitClassTarget(predicates: $predicates) === true) {
				$found[(string) $subject] = true;
			}
		}

		return array_slice(array_keys($found), 0, self::TARGETS_REPORTED);
	}//end targetsFound()
}//end class
