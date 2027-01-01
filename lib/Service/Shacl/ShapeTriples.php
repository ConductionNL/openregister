<?php

/**
 * ShapeTriples: a shapes graph as RDF/PHP, walked from the shapes that target a class.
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

/**
 * The walks the slicer needs over a shapes document held as RDF/PHP
 * (`subject => predicate => [{type, value}]`): which shapes target a class,
 * which shapes those reach through `sh:property`, `sh:node`, `sh:and`,
 * `sh:or`, `sh:xone`, `sh:not` and `sh:qualifiedValueShape`, and the blank
 * nodes (lists, `sh:in`, path expressions) a kept subject brings along.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class ShapeTriples
{

	public const SH = 'http://www.w3.org/ns/shacl#';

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
	 * The types that make a subject a shape.
	 */
	private const SHAPE_TYPES = [self::SH.'NodeShape', self::SH.'PropertyShape'];

	/**
	 * The classes that, together with a shape type, make a shape its own class target.
	 *
	 * Only rdfs:Class, as SHACL 2.1.3.3 and the engine's TargetResolver read it: an
	 * owl:Class alone would be kept as a root while the engine never targets it,
	 * so writes would pass unchecked.
	 */
	private const CLASS_TYPES = ['http://www.w3.org/2000/01/rdf-schema#Class'];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples The graph as RDF/PHP.
	 */
	public function __construct(
		private readonly array $triples,
	) {
	}//end __construct()

	/**
	 * The shapes that target a class: by `sh:targetClass`, `sh:targetNode`, or as the class itself.
	 *
	 * @param string $classIri The class IRI.
	 *
	 * @return list<string> The root shapes.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function rootsFor(string $classIri): array {
		$roots = array_filter(
			array_keys($this->triples),
			fn (int|string $subject): bool => $this->targets(subject: (string) $subject, classIri: $classIri)
		);

		return array_values(array_map('strval', $roots));
	}//end rootsFor()

	/**
	 * Every shape reachable from the roots, roots first, each once.
	 *
	 * @param list<string> $roots The root shapes.
	 *
	 * @return list<string> The reached shapes.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function reachable(array $roots): array {
		$reached = [];
		$queue   = $roots;
		while ($queue !== []) {
			$shape = (string) array_shift($queue);
			if (isset($reached[$shape]) === false) {
				$reached[$shape] = true;
				$queue = array_merge($queue, $this->linked(shape: $shape));
			}
		}

		return array_map('strval', array_keys($reached));
	}//end reachable()

	/**
	 * The subjects plus the blank nodes their triples lead to, as RDF/PHP.
	 *
	 * @param list<string> $subjects The subjects to keep.
	 *
	 * @return array<string, array<string, list<array<string, string>>>> The kept triples.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function withStructure(array $subjects): array {
		$kept  = [];
		$queue = $subjects;
		while ($queue !== []) {
			$subject = (string) array_shift($queue);
			if (isset($kept[$subject]) === false && isset($this->triples[$subject]) === true) {
				$kept[$subject] = $this->triples[$subject];
				$queue = array_merge($queue, $this->blankNodes(subject: $subject));
			}
		}

		return $kept;
	}//end withStructure()

	/**
	 * What the document does target, for a refusal: target classes and nodes, and classes that are shapes.
	 *
	 * @param int $limit How many to name.
	 *
	 * @return list<string> The target IRIs.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function targetsFound(int $limit): array {
		$found = [];
		foreach (array_keys($this->triples) as $subject) {
			$subject = (string) $subject;
			$named   = array_merge(
				$this->objects(subject: $subject, predicate: self::SH.'targetClass'),
				$this->objects(subject: $subject, predicate: self::SH.'targetNode')
			);
			if ($this->isClassShape(subject: $subject) === true) {
				$named[] = $subject;
			}

			$found += array_fill_keys(array_filter($named, static fn (string $iri): bool => str_starts_with($iri, '_:') === false), true);
		}

		return array_slice(array_map('strval', array_keys($found)), 0, $limit);
	}//end targetsFound()

	/**
	 * Whether a subject targets the class.
	 *
	 * @param string $subject  The subject.
	 * @param string $classIri The class IRI.
	 *
	 * @return bool True for a root shape.
	 */
	private function targets(string $subject, string $classIri): bool {
		return in_array($classIri, $this->objects(subject: $subject, predicate: self::SH.'targetClass'), true) === true
			|| in_array($classIri, $this->objects(subject: $subject, predicate: self::SH.'targetNode'), true) === true
			|| ($subject === $classIri && $this->isClassShape(subject: $subject) === true);
	}//end targets()

	/**
	 * Whether a subject is both a shape and a class (SHACL 2.1.3.3, an implicit class target).
	 *
	 * @param string $subject The subject.
	 *
	 * @return bool True when it is.
	 */
	private function isClassShape(string $subject): bool {
		$types = $this->objects(subject: $subject, predicate: self::RDF.'type');

		return array_intersect($types, self::SHAPE_TYPES) !== [] && array_intersect($types, self::CLASS_TYPES) !== [];
	}//end isClassShape()

	/**
	 * The shapes one shape points at.
	 *
	 * @param string $shape The shape.
	 *
	 * @return list<string> The linked shapes.
	 */
	private function linked(string $shape): array {
		$linked = [];
		foreach (self::SHAPE_LINKS as $link) {
			$linked = array_merge($linked, $this->objects(subject: $shape, predicate: self::SH.$link));
		}

		foreach (self::SHAPE_LISTS as $link) {
			foreach ($this->objects(subject: $shape, predicate: self::SH.$link) as $head) {
				$linked = array_merge($linked, $this->listMembers(head: $head));
			}
		}

		return $linked;
	}//end linked()

	/**
	 * The IRI and blank node members of an RDF list; a cycle ends it.
	 *
	 * @param string $head The list's head.
	 *
	 * @return list<string> The members.
	 */
	private function listMembers(string $head): array {
		$members = [];
		$seen    = [];
		$cell    = $head;
		while ($cell !== self::RDF.'nil' && isset($seen[$cell]) === false) {
			$seen[$cell] = true;
			$members     = array_merge($members, $this->objects(subject: $cell, predicate: self::RDF.'first'));
			$cell        = ($this->objects(subject: $cell, predicate: self::RDF.'rest')[0] ?? self::RDF.'nil');
		}

		return $members;
	}//end listMembers()

	/**
	 * The blank nodes a subject's triples point at.
	 *
	 * @param string $subject The subject.
	 *
	 * @return list<string> The blank nodes.
	 */
	private function blankNodes(string $subject): array {
		$objects = array_merge([], ...array_values($this->triples[$subject]));
		$blanks  = array_filter($objects, static fn (array $object): bool => $object['type'] === 'bnode');

		return array_values(array_map(static fn (array $object): string => $object['value'], $blanks));
	}//end blankNodes()

	/**
	 * The IRI and blank node objects of a subject's predicate.
	 *
	 * @param string $subject   The subject.
	 * @param string $predicate The predicate IRI.
	 *
	 * @return list<string> The objects; literals are left out.
	 */
	private function objects(string $subject, string $predicate): array {
		$objects = array_filter(($this->triples[$subject][$predicate] ?? []), static fn (array $object): bool => $object['type'] !== 'literal');

		return array_values(array_map(static fn (array $object): string => $object['value'], $objects));
	}//end objects()
}//end class
