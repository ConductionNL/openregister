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
	 * The operations on a scalar property: insert, then delete.
	 */
	private const SCALAR = ['set', 'unset'];

	/**
	 * The operations on a list property: insert, then delete.
	 */
	private const LISTED = ['append', 'pull'];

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
	 * Add a node's triples to its patch, following blank nodes into nested nodes.
	 *
	 * @param Traversal $walk  Insert or delete, the graph's subjects and the blank nodes followed.
	 * @param NodeVisit $visit The node: its patch, shape, pointer and triples.
	 *
	 * @return void
	 *
	 * @throws UpdateRefusal When a triple cannot be expressed as a change of the node.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function apply(Traversal $walk, NodeVisit $visit): void {
		foreach ($visit->triples as $triple) {
			if (self::isType(triple: $triple) === true) {
				continue;
			}

			$slot = $this->slotOf(visit: $visit, triple: $triple);
			if ($slot->child !== null) {
				$this->applyNested(walk: $walk, slot: $slot);
				continue;
			}

			$this->applyValue(walk: $walk, slot: $slot);
		}
	}//end apply()

	/**
	 * Where a triple lands in the node's patch.
	 *
	 * @param NodeVisit                      $visit  The node.
	 * @param array<int,array<string,mixed>> $triple The triple.
	 *
	 * @return TripleSlot
	 *
	 * @throws UpdateRefusal For a metadata predicate or one that maps to no property.
	 */
	private function slotOf(NodeVisit $visit, array $triple): TripleSlot {
		[$property, $shape] = $this->propertyOf(node: $visit->node, triple: $triple);
		return new TripleSlot(
			patch: $visit->patch,
			triple: $triple,
			path: $visit->pointer . '/' . $property,
			shape: $shape
		)->withChild(child: ($visit->node->nested[$property] ?? null));
	}//end slotOf()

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
		if ($property !== null && str_starts_with($property, self::METADATA_PREFIX) === true) {
			throw new UpdateRefusal(refusal: 'metadata_readonly', iri: $label, detail: 'metadata ' . $predicate . ' is read-only');
		}

		$shape = ($node->properties[$property ?? ''] ?? null);
		if ($shape === null || ($triple[1]['type'] ?? '') !== 'iri') {
			throw new UpdateRefusal(refusal: 'unknown_predicate', iri: $label, detail: 'no property maps ' . $predicate);
		}

		return [$property, $shape];
	}//end propertyOf()

	/**
	 * Add one plain value to the patch: set or append on insert, unset or pull on delete.
	 *
	 * @param Traversal  $walk Insert or delete.
	 * @param TripleSlot $slot Where the triple lands.
	 *
	 * @return void
	 */
	private function applyValue(Traversal $walk, TripleSlot $slot): void {
		$term  = new ObjectTerm(term: $slot->triple[2], subject: self::label(term: $slot->triple[0]));
		$value = $this->terms->convert(property: $slot->valueShape(), term: $term);
		if ($term->lang !== null && is_array($value) === true) {
			$path = $slot->path . '/' . array_key_first($value);
			$slot->patch->add(operation: new PatchOperation(op: self::operation(insert: $walk->insert, ops: self::SCALAR), path: $path, value: reset($value)));
			return;
		}

		if ($slot->isList() === true) {
			$slot->add(op: self::operation(insert: $walk->insert, ops: self::LISTED), value: $value);
			return;
		}

		$slot->add(op: self::operation(insert: $walk->insert, ops: self::SCALAR), value: $value);
	}//end applyValue()

	/**
	 * Follow a blank node into a nested node: its values change the nested object,
	 * or, for a list, become one element appended (insert) or pulled (delete).
	 *
	 * @param Traversal  $walk Insert or delete, the graph's subjects and the blank nodes followed.
	 * @param TripleSlot $slot Where the triple lands, with the nested node's shape.
	 *
	 * @return void
	 */
	private function applyNested(Traversal $walk, TripleSlot $slot): void {
		$key = $this->nestedKey(walk: $walk, slot: $slot);
		if ($key === null) {
			return;
		}

		$walk    = $walk->follow(key: $key);
		$triples = $walk->triplesOf(key: $key);
		if ($slot->isList() === false) {
			$this->apply(walk: $walk, visit: new NodeVisit(patch: $slot->patch, node: $slot->child, pointer: $slot->path, triples: $triples));
			return;
		}

		$element = new ObjectPatch(target: $slot->patch->target, create: true);
		$this->apply(walk: $walk->asInsert(), visit: new NodeVisit(patch: $element, node: $slot->child, pointer: '', triples: $triples));
		$slot->add(op: self::operation(insert: $walk->insert, ops: self::LISTED), value: $element->applyTo(data: []));
	}//end applyNested()

	/**
	 * The key of the blank node a triple links, or null for the skolem IRI of an
	 * existing nested node (its values come with its own subject).
	 *
	 * @param Traversal  $walk The blank nodes followed so far.
	 * @param TripleSlot $slot Where the triple lands.
	 *
	 * @return string|null
	 *
	 * @throws UpdateRefusal When the object is neither a fresh blank node nor a skolem IRI.
	 */
	private function nestedKey(Traversal $walk, TripleSlot $slot): ?string {
		$object = $slot->triple[2];
		if ($this->isSkolemLink(object: $object) === true) {
			return null;
		}

		$key = self::key(term: $object);
		if (($object['type'] ?? '') !== 'bnode' || $walk->hasSeen(key: $key) === true) {
			$detail = 'a nested node is a blank node or a skolem IRI';
			throw new UpdateRefusal(refusal: 'datatype_mismatch', iri: self::label(term: $slot->triple[0]), detail: $detail);
		}

		return $key;
	}//end nestedKey()

	/**
	 * Whether an object term is the skolem IRI of an existing nested node.
	 *
	 * @param array<string,mixed> $object The object term.
	 *
	 * @return bool
	 */
	private function isSkolemLink(array $object): bool {
		if (($object['type'] ?? '') !== 'iri') {
			return false;
		}

		return $this->iris->resolveObject(iri: (string) $object['value'])?->isSkolem() === true;
	}//end isSkolemLink()

	/**
	 * The patch operation for an insert or a delete.
	 *
	 * @param bool                     $insert Whether the triple is inserted.
	 * @param array{0: string, 1: string} $ops    The operation for an insert, then for a delete.
	 *
	 * @return string
	 */
	private static function operation(bool $insert, array $ops): string {
		if ($insert === true) {
			return $ops[0];
		}

		return $ops[1];
	}//end operation()
}//end class
