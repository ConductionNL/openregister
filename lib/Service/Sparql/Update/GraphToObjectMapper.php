<?php

/**
 * OpenRegister GraphToObjectMapper
 *
 * Maps the quads of INSERT DATA and DELETE DATA onto one JSON patch per object.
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

use Closure;
use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\IriTarget;
use OCA\OpenRegister\Service\Sparql\ObjectRef;
use Symfony\Component\Uid\Uuid;

/**
 * Maps the quads of INSERT DATA and DELETE DATA onto one JSON patch per object.
 *
 * The graph names the register; triples are grouped by subject and each
 * subject is classified as design 5.2 says: an existing thing IRI is an
 * update, a free thing IRI of this instance a create with that uuid, a typed
 * blank node a create with a minted uuid, a skolem IRI or a blank node held by
 * a nested-object property a nested node of its parent, and anything else is
 * refused `foreign_subject`. Predicates map back to properties through the
 * caller's predicate map and object terms convert to the property's JSON type.
 * The mapping writes nothing: every refusal is thrown before the write path
 * (H.3) hands the patches to ObjectService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class GraphToObjectMapper {

	use TermKeys;

	/**
	 * The most objects one request may touch.
	 */
	public const MAX_OBJECTS = 500;

	/**
	 * Makes the uuid of an object created from a blank node.
	 *
	 * @var Closure():string
	 */
	private readonly Closure $mint;

	/**
	 * Adds a node's triples to its object's patch.
	 *
	 * @var TripleApplier
	 */
	private readonly TripleApplier $applier;

	/**
	 * The patches of the request being mapped, by object key.
	 *
	 * @var array<string,ObjectPatch>
	 */
	private array $patches = [];

	/**
	 * Build the mapper.
	 *
	 * @param IriResolver        $iris      Classifies subject and graph IRIs.
	 * @param TermConverter      $terms     Converts object terms.
	 * @param UpdateCatalogue    $catalogue The registers' schemas and the objects that exist.
	 * @param (Closure():string)|null $mint      Makes a uuid for a created blank node.
	 */
	public function __construct(
		private readonly IriResolver $iris,
		private readonly TermConverter $terms,
		private readonly UpdateCatalogue $catalogue,
		?Closure $mint=null,
	) {
		$this->mint    = ($mint ?? static fn (): string => Uuid::v4()->toRfc4122());
		$this->applier = new TripleApplier(iris: $iris, terms: $terms);
	}//end __construct()

	/**
	 * The patches for the quads of one INSERT DATA or DELETE DATA.
	 *
	 * @param bool                                                                     $insert True for INSERT DATA, false for DELETE DATA.
	 * @param list<array{graph: array<string,mixed>|null, triple: array<int,array<string,mixed>>}> $quads  The parser's quads.
	 *
	 * @return list<ObjectPatch> One patch per object, in the order first named.
	 *
	 * @throws UpdateRefusal When any quad cannot be expressed as an object change.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function map(bool $insert, array $quads): array {
		$this->patches = [];
		foreach ($this->byGraph(quads: $quads) as $graph => $triples) {
			$this->mapGraph(insert: $insert, register: (string)$graph, triples: $triples);
		}

		return array_values($this->patches);
	}//end map()

	/**
	 * The thing IRIs of the objects the patches create.
	 *
	 * @param list<ObjectPatch> $patches The patches.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function createdIris(array $patches): array {
		$created = array_filter($patches, static fn (ObjectPatch $patch): bool => $patch->create);
		return array_values(array_map(fn (ObjectPatch $patch): string => $this->iris->thingIri(object: $patch->target), $created));
	}//end createdIris()

	/**
	 * The triples per register; a quad outside a register graph is refused.
	 *
	 * @param list<array{graph: array<string,mixed>|null, triple: array<int,array<string,mixed>>}> $quads The quads.
	 *
	 * @return array<string,list<array<int,array<string,mixed>>>>
	 */
	private function byGraph(array $quads): array {
		$graphs = [];
		foreach ($quads as $quad) {
			$subject = self::label(term: $quad['triple'][0]);
			if ($quad['graph'] === null) {
				throw new UpdateRefusal(refusal: 'graph_required', iri: $subject, detail: 'an update names its register with GRAPH');
			}

			$register = null;
			if (($quad['graph']['type'] ?? '') === 'iri') {
				$register = $this->iris->resolveRegister(iri: (string)$quad['graph']['value']);
			}

			if ($register === null) {
				throw new UpdateRefusal(refusal: 'graph_required', iri: self::label(term: $quad['graph']), detail: 'the graph is not a register');
			}

			$graphs[$register][] = $quad['triple'];
		}

		return $graphs;
	}//end byGraph()

	/**
	 * Map the triples of one register graph.
	 *
	 * @param bool                                   $insert   Insert or delete.
	 * @param string                                 $register The register slug.
	 * @param list<array<int,array<string,mixed>>>   $triples  The triples.
	 *
	 * @return void
	 */
	private function mapGraph(bool $insert, string $register, array $triples): void {
		$subjects = [];
		$held     = [];
		foreach ($triples as $triple) {
			$subjects[self::key(term: $triple[0])][] = $triple;
			if (($triple[2]['type'] ?? '') === 'bnode') {
				$held[self::key(term: $triple[2])] = true;
			}
		}

		$top = array_diff_key($subjects, $held);
		if (count($this->patches) + count($top) > self::MAX_OBJECTS) {
			throw new UpdateRefusal(
				refusal: 'too_many_objects',
				iri: $this->iris->registerIri(register: $register),
				detail: 'one update touches at most ' . self::MAX_OBJECTS . ' objects'
			);
		}

		$schemas = $this->catalogue->schemas(register: $register);
		foreach ($top as $own) {
			$subject = $own[0][0];
			[$patch, $node, $pointer] = $this->classify(insert: $insert, register: $register, schemas: $schemas, subject: $subject, triples: $own);
			$walk = new Traversal(insert: $insert, subjects: $subjects);
			$this->applier->apply(walk: $walk, visit: new NodeVisit(patch: $patch, node: $node, pointer: $pointer, triples: $own));
		}
	}//end mapGraph()

	/**
	 * Classify a subject: the patch it adds to, its node shape and its pointer.
	 *
	 * @param bool                                 $insert   Insert or delete.
	 * @param string                               $register The register slug.
	 * @param array<string,SchemaTarget>           $schemas  The register's schemas.
	 * @param array<string,mixed>                  $subject  The subject term.
	 * @param list<array<int,array<string,mixed>>> $triples  The subject's triples.
	 *
	 * @return array{0: ObjectPatch, 1: NodeShape, 2: string}
	 */
	private function classify(bool $insert, string $register, array $schemas, array $subject, array $triples): array {
		$label = self::label(term: $subject);
		if (($subject['type'] ?? '') === 'bnode') {
			return $this->classifyBlank(insert: $insert, schemas: $schemas, triples: $triples, label: $label);
		}

		$target = null;
		if (($subject['type'] ?? '') === 'iri') {
			$target = $this->iris->resolveObject(iri: (string)$subject['value']);
		}

		if ($target === null) {
			throw new UpdateRefusal(refusal: 'foreign_subject', iri: $label, detail: 'the subject is not an object of this instance');
		}

		if ($target->object->table->register !== $register) {
			throw new UpdateRefusal(refusal: 'cross_graph_subject', iri: $label, detail: 'the object lives in register ' . $target->object->table->register);
		}

		$schema = ($schemas[$target->object->table->schema] ?? null);
		if ($schema === null) {
			throw new UpdateRefusal(refusal: 'schema_not_in_register', iri: $label, detail: 'the register has no schema ' . $target->object->table->schema);
		}

		$exists = $this->catalogue->exists(object: $target->object);
		$node   = $this->storedNode(insert: $insert, schema: $schema, target: $target, exists: $exists, label: $label);

		$this->checkType(schema: $schema, triples: $triples, label: $label, nested: $target->isSkolem());
		return [$this->patchFor(ref: $target->object, create: $exists === false), $node, $target->pointer];
	}//end classify()

	/**
	 * The shape of the node an IRI subject names; only an insert at the object itself may create it.
	 *
	 * @param bool         $insert Insert or delete.
	 * @param SchemaTarget $schema The object's schema.
	 * @param IriTarget    $target The resolved subject.
	 * @param bool         $exists Whether the object is stored.
	 * @param string       $label  The subject label.
	 *
	 * @return NodeShape
	 *
	 * @throws UpdateRefusal When the subject names no node of a stored object.
	 */
	private function storedNode(bool $insert, SchemaTarget $schema, IriTarget $target, bool $exists, string $label): NodeShape {
		$node = $schema->shape->at(pointer: $target->pointer);
		if ($node === null || ($exists === false && ($target->isSkolem() === true || $insert === false))) {
			throw new UpdateRefusal(refusal: 'foreign_subject', iri: $label, detail: 'the subject names no node of a stored object');
		}

		return $node;
	}//end storedNode()

	/**
	 * A typed blank-node subject: a create with a minted uuid.
	 *
	 * @param bool                                 $insert  Insert or delete.
	 * @param array<string,SchemaTarget>           $schemas The register's schemas.
	 * @param list<array<int,array<string,mixed>>> $triples The node's triples.
	 * @param string                               $label   The node label.
	 *
	 * @return array{0: ObjectPatch, 1: NodeShape, 2: string}
	 *
	 * @throws UpdateRefusal On a delete, which a blank node cannot name.
	 */
	private function classifyBlank(bool $insert, array $schemas, array $triples, string $label): array {
		$schema = $this->typedSchema(schemas: $schemas, triples: $triples, label: $label);
		if ($insert === false) {
			throw new UpdateRefusal(refusal: 'foreign_subject', iri: $label, detail: 'a blank node names no stored object to delete from');
		}

		$ref = new ObjectRef(table: $schema->table, uuid: ($this->mint)());
		return [$this->patchFor(ref: $ref, create: true), $schema->shape, ''];
	}//end classifyBlank()

	/**
	 * The schema a blank node's `rdf:type` names.
	 *
	 * @param array<string,SchemaTarget>           $schemas The register's schemas.
	 * @param list<array<int,array<string,mixed>>> $triples The node's triples.
	 * @param string                               $label   The node label.
	 *
	 * @return SchemaTarget
	 */
	private function typedSchema(array $schemas, array $triples, string $label): SchemaTarget {
		foreach ($triples as $triple) {
			if (self::isType(triple: $triple) === false) {
				continue;
			}

			foreach ($schemas as $schema) {
				if ($schema->typeIri === ($triple[2]['value'] ?? null)) {
					return $schema;
				}
			}

			throw new UpdateRefusal(
				refusal: 'schema_not_in_register',
				iri: $label,
				detail: 'no schema of the register has type ' . self::label(term: $triple[2])
			);
		}

		throw new UpdateRefusal(refusal: 'foreign_subject', iri: $label, detail: 'a blank node without rdf:type names no object');
	}//end typedSchema()

	/**
	 * Refuse an `rdf:type` other than the object's own schema type.
	 *
	 * @param SchemaTarget                         $schema  The object's schema.
	 * @param list<array<int,array<string,mixed>>> $triples The subject's triples.
	 * @param string                               $label   The subject IRI.
	 * @param bool                                 $nested  Whether the subject is a nested node.
	 *
	 * @return void
	 */
	private function checkType(SchemaTarget $schema, array $triples, string $label, bool $nested): void {
		foreach ($triples as $triple) {
			if (self::isType(triple: $triple) === true && $nested === false && ($triple[2]['value'] ?? null) !== $schema->typeIri) {
				throw new UpdateRefusal(refusal: 'type_change_refused', iri: $label, detail: 'the object is of type ' . $schema->typeIri);
			}
		}
	}//end checkType()

	/**
	 * The patch of an object, shared by its thing IRI and its skolem IRIs.
	 *
	 * @param ObjectRef $ref    The object.
	 * @param bool      $create Whether it is created.
	 *
	 * @return ObjectPatch
	 */
	private function patchFor(ObjectRef $ref, bool $create): ObjectPatch {
		$key = $ref->table->register . '/' . $ref->table->schema . '/' . $ref->uuid;
		if (isset($this->patches[$key]) === false) {
			$this->patches[$key] = new ObjectPatch(target: $ref, create: $create);
		}

		return $this->patches[$key];
	}//end patchFor()
}//end class
