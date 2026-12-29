<?php

/**
 * OpenRegister TripleApplier
 *
 * Adds the triples of one node of a SPARQL update graph to its object's JSON patch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\PropertyShape;

/**
 * Adds the triples of one node of a SPARQL update graph to its object's JSON patch.
 *
 * Each predicate maps back to a property of the node's shape and each object
 * term converts to that property's JSON type. A nested-object property is
 * followed into its blank node; a skolem IRI names a nested node whose values
 * come with its own subject. Metadata predicates and predicates that map to no
 * property are refused before anything is written.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TripleApplier {

	use TermKeys;

	/**
	 * Metadata properties: they have a predicate but are never written.
	 */
	private const METADATA_PREFIX = '_';

	/**
	 * Build the applier.
	 *
	 * @param IriResolver   $iris  Recognises skolem IRIs of nested nodes.
	 * @param TermConverter $terms Converts object terms.
	 */
	public function __construct(
		private readonly IriResolver $iris,
		private readonly TermConverter $terms,
	) {
	}//end __construct()

	/**
	 * Add a node's triples to a patch, following blank nodes into nested nodes.
	 *
	 * @param bool                                               $insert   Insert or delete.
	 * @param ObjectPatch                                        $patch    The object's patch.
	 * @param NodeShape                                          $node     The node's shape.
	 * @param string                                             $pointer  The node's JSON pointer in the object.
	 * @param list<array<int,array<string,mixed>>>               $triples  The node's triples.
	 * @param array<string,list<array<int,array<string,mixed>>>> $subjects Every subject's triples in the graph.
	 * @param array<string,bool>                                 $seen     Blank nodes already followed.
	 *
	 * @return void
	 *
	 * @throws UpdateRefusal When a triple cannot be expressed as a change of the node.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function apply(
		bool $insert,
		ObjectPatch $patch,
		NodeShape $node,
		string $pointer,
		array $triples,
		array $subjects,
		array $seen
	): void {
		foreach ($triples as $triple) {
			if (self::isType(triple: $triple) === true) {
				continue;
			}

			[$property, $shape] = $this->propertyOf(node: $node, triple: $triple);
			$path  = $pointer . '/' . $property;
			$list  = $shape->get(key: 'type') === 'array';
			$child = ($node->nested[$property] ?? null);
			if ($child !== null) {
				$this->applyNested(insert: $insert, patch: $patch, child: $child, path: $path, list: $list, triple: $triple, subjects: $subjects, seen: $seen);
				continue;
			}

			$this->applyValue(insert: $insert, patch: $patch, shape: $shape, path: $path, list: $list, triple: $triple);
		}
	}//end apply()

	/**
	 * The property a triple's predicate maps to, and its shape.
	 *
	 * @param NodeShape                      $node   The node's shape.
	 * @param array<int,array<string,mixed>> $triple The triple.
	 *
	 * @return array{0: string, 1: PropertyShape}
	 *
	 * @throws UpdateRefusal For a metadata predicate or one that maps to no property.
	 */
	private function propertyOf(NodeShape $node, array $triple): array {
		$label     = self::label(term: $triple[0]);
		$predicate = (string) ($triple[1]['value'] ?? '');
		$property  = $node->propertyFor(predicate: $predicate);
		if ($property === null || ($triple[1]['type'] ?? '') !== 'iri') {
			throw new UpdateRefusal(refusal: 'unknown_predicate', iri: $label, detail: 'no property maps ' . $predicate);
		}

		if (str_starts_with($property, self::METADATA_PREFIX) === true) {
			throw new UpdateRefusal(refusal: 'metadata_readonly', iri: $label, detail: 'metadata ' . $predicate . ' is read-only');
		}

		$shape = ($node->properties[$property] ?? null);
		if ($shape === null) {
			throw new UpdateRefusal(refusal: 'unknown_predicate', iri: $label, detail: 'no property maps ' . $predicate);
		}

		return [$property, $shape];
	}//end propertyOf()

	/**
	 * Add one plain value to the patch: set or append on insert, unset or pull on delete.
	 *
	 * @param bool                           $insert Insert or delete.
	 * @param ObjectPatch                    $patch  The object's patch.
	 * @param PropertyShape                  $shape  The property's shape.
	 * @param string                         $path   The property's JSON pointer.
	 * @param bool                           $list   Whether the property is a list.
	 * @param array<int,array<string,mixed>> $triple The triple.
	 *
	 * @return void
	 */
	private function applyValue(bool $insert, ObjectPatch $patch, PropertyShape $shape, string $path, bool $list, array $triple): void {
		$valueShape = $shape;
		if ($list === true) {
			$valueShape = $shape->items();
		}

		$value = $this->terms->convert(property: $valueShape, term: $triple[2], subject: self::label(term: $triple[0]));
		if (isset($triple[2]['lang']) === true && is_array($value) === true) {
			$patch->add(
				op: self::operation(insert: $insert, single: 'set', removal: 'unset'),
				path: $path . '/' . array_key_first($value),
				value: reset($value)
			);
			return;
		}

		if ($list === true) {
			$patch->add(op: self::operation(insert: $insert, single: 'append', removal: 'pull'), path: $path, value: $value);
			return;
		}

		$patch->add(op: self::operation(insert: $insert, single: 'set', removal: 'unset'), path: $path, value: $value);
	}//end applyValue()

	/**
	 * A nested-object property's value: a blank node to follow, or a skolem IRI.
	 *
	 * @param bool                                               $insert   Insert or delete.
	 * @param ObjectPatch                                        $patch    The object's patch.
	 * @param NodeShape                                          $child    The nested node's shape.
	 * @param string                                             $path     The property's JSON pointer.
	 * @param bool                                               $list     Whether the property is a list of nodes.
	 * @param array<int,array<string,mixed>>                     $triple   The triple linking the node.
	 * @param array<string,list<array<int,array<string,mixed>>>> $subjects Every subject's triples in the graph.
	 * @param array<string,bool>                                 $seen     Blank nodes already followed.
	 *
	 * @return void
	 */
	private function applyNested(
		bool $insert,
		ObjectPatch $patch,
		NodeShape $child,
		string $path,
		bool $list,
		array $triple,
		array $subjects,
		array $seen
	): void {
		$object = $triple[2];
		if (($object['type'] ?? '') === 'iri' && $this->iris->resolveObject(iri: (string)$object['value'])?->isSkolem() === true) {
			// The link to an existing nested node: its values come with its own subject.
			return;
		}

		$key = self::key(term: $object);
		if (($object['type'] ?? '') !== 'bnode' || isset($seen[$key]) === true) {
			throw new UpdateRefusal(refusal: 'datatype_mismatch', iri: self::label(term: $triple[0]), detail: 'a nested node is a blank node or a skolem IRI');
		}

		$seen[$key] = true;
		$triples    = ($subjects[$key] ?? []);
		if ($list === false) {
			$this->apply(insert: $insert, patch: $patch, node: $child, pointer: $path, triples: $triples, subjects: $subjects, seen: $seen);
			return;
		}

		$element = new ObjectPatch(target: $patch->target, create: true);
		$this->apply(insert: true, patch: $element, node: $child, pointer: '', triples: $triples, subjects: $subjects, seen: $seen);
		$patch->add(op: self::operation(insert: $insert, single: 'append', removal: 'pull'), path: $path, value: $element->applyTo(data: []));
	}//end applyNested()

	/**
	 * The patch operation for an insert or a delete.
	 *
	 * @param bool   $insert  Whether the triple is inserted.
	 * @param string $single  The operation for an insert.
	 * @param string $removal The operation for a delete.
	 *
	 * @return string
	 */
	private static function operation(bool $insert, string $single, string $removal): string {
		if ($insert === true) {
			return $single;
		}

		return $removal;
	}//end operation()
}//end class
