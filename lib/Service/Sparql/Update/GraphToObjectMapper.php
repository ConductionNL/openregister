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
			$scope = new GraphScope(insert: $insert, register: (string) $graph, schemas: $this->catalogue->schemas(register: (string) $graph));
			$this->mapGraph(scope: $scope, triples: $triples);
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
	 *
	 * @throws UpdateRefusal graph_required for a quad outside a register graph.
	 */
	private function byGraph(array $quads): array {
		$graphs = [];
		foreach ($quads as $quad) {
			$graphs[$this->registerOf(quad: $quad)][] = $quad['triple'];
		}

		return $graphs;
	}//end byGraph()

	/**
	 * The register a quad's graph names.
	 *
	 * @param array{graph: array<string,mixed>|null, triple: array<int,array<string,mixed>>} $quad The quad.
	 *
	 * @return string
	 *
	 * @throws UpdateRefusal graph_required when the quad has no graph or the graph is not a register.
	 */
	private function registerOf(array $quad): string {
		if ($quad['graph'] === null) {
			throw new UpdateRefusal(refusal: 'graph_required', iri: self::label(term: $quad['triple'][0]), detail: 'an update names its register with GRAPH');
		}

		$register = null;
		if (($quad['graph']['type'] ?? '') === 'iri') {
			$register = $this->iris->resolveRegister(iri: (string) $quad['graph']['value']);
		}

		if ($register === null) {
			throw new UpdateRefusal(refusal: 'graph_required', iri: self::label(term: $quad['graph']), detail: 'the graph is not a register');
		}

		return $register;
	}//end registerOf()

	/**
	 * Map the triples of one register graph.
	 *
	 * @param GraphScope                           $scope   The register graph.
	 * @param list<array<int,array<string,mixed>>> $triples The graph's triples.
	 *
	 * @return void
	 *
	 * @throws UpdateRefusal When a subject or triple cannot be mapped.
	 */
	private function mapGraph(GraphScope $scope, array $triples): void {
		$subjects = self::bySubject(triples: $triples);
		$top      = array_diff_key($subjects, self::heldNodes(triples: $triples));
		$this->checkLimit(scope: $scope, count: count($top));
		foreach ($top as $own) {
			$subject = new SubjectScope(graph: $scope, triples: $own);
			$this->applier->apply(walk: $scope->walk(subjects: $subjects), visit: $subject->visit(classified: $this->classify(subject: $subject)));
		}
	}//end mapGraph()

	/**
	 * The triples per subject key.
	 *
	 * @param list<array<int,array<string,mixed>>> $triples The triples.
	 *
	 * @return array<string,list<array<int,array<string,mixed>>>>
	 */
	private static function bySubject(array $triples): array {
		$subjects = [];
		foreach ($triples as $triple) {
			$subjects[self::key(term: $triple[0])][] = $triple;
		}

		return $subjects;
	}//end bySubject()

	/**
	 * The keys of the blank nodes that are the object of a triple: nested nodes, not top-level subjects.
	 *
	 * @param list<array<int,array<string,mixed>>> $triples The triples.
	 *
	 * @return array<string,true>
	 */
	private static function heldNodes(array $triples): array {
		$held = [];
		foreach ($triples as $triple) {
			if (($triple[2]['type'] ?? '') === 'bnode') {
				$held[self::key(term: $triple[2])] = true;
			}
		}

		return $held;
	}//end heldNodes()

	/**
	 * Refuse an update that touches more than MAX_OBJECTS objects.
	 *
	 * @param GraphScope $scope The register graph.
	 * @param int        $count The objects this graph adds.
	 *
	 * @return void
	 *
	 * @throws UpdateRefusal too_many_objects.
	 */
	private function checkLimit(GraphScope $scope, int $count): void {
		if (count($this->patches) + $count > self::MAX_OBJECTS) {
			throw new UpdateRefusal(
				refusal: 'too_many_objects',
				iri: $this->iris->registerIri(register: $scope->register),
				detail: 'one update touches at most ' . self::MAX_OBJECTS . ' objects'
			);
		}
	}//end checkLimit()

	/**
	 * Classify a subject: the patch it adds to, its node shape and its pointer.
	 *
	 * @param SubjectScope $subject The subject and its triples.
	 *
	 * @return array{0: ObjectPatch, 1: NodeShape, 2: string}
	 *
	 * @throws UpdateRefusal When the subject names no object it may change.
	 */
	private function classify(SubjectScope $subject): array {
		if ($subject->isBlank() === true) {
			return $this->classifyBlank(subject: $subject);
		}

		$target = $this->targetOf(subject: $subject);
		[$node, $exists] = $this->storedNode(subject: $subject, target: $target);
		self::checkType(subject: $subject, target: $target);
		return [$this->patchFor(ref: $target->object, create: $exists === false), $node, $target->pointer];
	}//end classify()

	/**
	 * The stored object (or nested node) an IRI subject names, in this register.
	 *
	 * @param SubjectScope $subject The subject.
	 *
	 * @return IriTarget
	 *
	 * @throws UpdateRefusal foreign_subject or cross_graph_subject.
	 */
	private function targetOf(SubjectScope $subject): IriTarget {
		$target = null;
		if (($subject->subject()['type'] ?? '') === 'iri') {
			$target = $this->iris->resolveObject(iri: (string) $subject->subject()['value']);
		}

		if ($target === null) {
			throw new UpdateRefusal(refusal: 'foreign_subject', iri: $subject->iri(), detail: 'the subject is not an object of this instance');
		}

		$register = $target->object->table->register;
		if ($register !== $subject->graph->register) {
			throw new UpdateRefusal(refusal: 'cross_graph_subject', iri: $subject->iri(), detail: 'the object lives in register ' . $register);
		}

		return $target;
	}//end targetOf()

	/**
	 * The shape of the node an IRI subject names, and whether its object exists;
	 * only an insert at the object itself may create it.
	 *
	 * @param SubjectScope $subject The subject.
	 * @param IriTarget    $target  The object it names.
	 *
	 * @return array{0: NodeShape, 1: bool}
	 *
	 * @throws UpdateRefusal foreign_subject when it names no node it may change.
	 */
	private function storedNode(SubjectScope $subject, IriTarget $target): array {
		$schema = $subject->schemaOf(target: $target);
		$exists = $this->catalogue->exists(object: $target->object);
		$node   = $schema->shape->at(pointer: $target->pointer);
		if ($node === null || ($exists === false && ($target->isSkolem() === true || $subject->graph->insert === false))) {
			throw new UpdateRefusal(refusal: 'foreign_subject', iri: $subject->iri(), detail: 'the subject names no node of a stored object');
		}

		return [$node, $exists];
	}//end storedNode()

	/**
	 * A typed blank-node subject: a create with a minted uuid.
	 *
	 * @param SubjectScope $subject The blank-node subject.
	 *
	 * @return array{0: ObjectPatch, 1: NodeShape, 2: string}
	 *
	 * @throws UpdateRefusal On delete, without a type, or when the type names no schema.
	 */
	private function classifyBlank(SubjectScope $subject): array {
		if ($subject->graph->insert === false) {
			throw new UpdateRefusal(refusal: 'foreign_subject', iri: $subject->iri(), detail: 'a blank node names no stored object to delete from');
		}

		$schema = $subject->typedSchema();

		$ref = new ObjectRef(table: $schema->table, uuid: ($this->mint)());
		return [$this->patchFor(ref: $ref, create: true), $schema->shape, ''];
	}//end classifyBlank()

	/**
	 * Refuse an `rdf:type` other than the object's own schema type; a nested node's type is not checked.
	 *
	 * @param SubjectScope $subject The subject and its triples.
	 * @param IriTarget    $target  The object it names.
	 *
	 * @return void
	 *
	 * @throws UpdateRefusal type_change_refused.
	 */
	private static function checkType(SubjectScope $subject, IriTarget $target): void {
		if ($target->isSkolem() === true) {
			return;
		}

		$typeIri = $subject->schemaOf(target: $target)->typeIri;
		foreach ($subject->triples as $triple) {
			if (self::isType(triple: $triple) === true && ($triple[2]['value'] ?? null) !== $typeIri) {
				throw new UpdateRefusal(refusal: 'type_change_refused', iri: $subject->iri(), detail: 'the object is of type ' . $typeIri);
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
