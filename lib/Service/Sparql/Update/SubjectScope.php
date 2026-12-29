<?php

/**
 * OpenRegister SubjectScope
 *
 * One top-level subject of a register graph, with its triples.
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

use OCA\OpenRegister\Service\Sparql\IriTarget;

/**
 * One top-level subject of a register graph: the graph and the triples whose
 * subject it is (all with the same subject term).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class SubjectScope {

	use TermKeys;

	/**
	 * Name the subject.
	 *
	 * @param GraphScope                           $graph   The register graph.
	 * @param list<array<int,array<string,mixed>>> $triples The subject's triples, at least one.
	 */
	public function __construct(
		public readonly GraphScope $graph,
		public readonly array $triples,
	) {
	}//end __construct()

	/**
	 * The subject term.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function subject(): array {
		return $this->triples[0][0];
	}//end subject()

	/**
	 * The subject's IRI or blank-node label, for a refusal.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function iri(): string {
		return self::label(term: $this->subject());
	}//end iri()

	/**
	 * The walk of this subject's node, once classified.
	 *
	 * @param array{0: ObjectPatch, 1: NodeShape, 2: string} $classified The patch it adds to, its node shape and its pointer.
	 *
	 * @return NodeVisit
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function visit(array $classified): NodeVisit {
		return new NodeVisit(patch: $classified[0], node: $classified[1], pointer: $classified[2], triples: $this->triples);
	}//end visit()

	/**
	 * Whether the subject is a blank node.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function isBlank(): bool {
		return ($this->subject()['type'] ?? '') === 'bnode';
	}//end isBlank()

	/**
	 * The schema of the object an IRI subject names.
	 *
	 * @param IriTarget $target The object it names.
	 *
	 * @return SchemaTarget
	 *
	 * @throws UpdateRefusal schema_not_in_register.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function schemaOf(IriTarget $target): SchemaTarget {
		$slug   = $target->object->table->schema;
		$schema = ($this->graph->schemas[$slug] ?? null);
		if ($schema === null) {
			throw new UpdateRefusal(refusal: 'schema_not_in_register', iri: $this->iri(), detail: 'the register has no schema ' . $slug);
		}

		return $schema;
	}//end schemaOf()


	/**
	 * The schema a blank node's first `rdf:type` names.
	 *
	 *
	 * @return SchemaTarget
	 *
	 * @throws UpdateRefusal When there is no type, or no schema of the register has it.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function typedSchema(): SchemaTarget {
		foreach ($this->triples as $triple) {
			if (self::isType(triple: $triple) === true) {
				return $this->schemaTyped(type: $triple[2]);
			}
		}

		throw new UpdateRefusal(refusal: 'foreign_subject', iri: $this->iri(), detail: 'a blank node without rdf:type names no object');
	}//end typedSchema()


	/**
	 * The register's schema whose type IRI is the given type.
	 *
	 * @param array<string,mixed> $type The `rdf:type` object term.
	 *
	 * @return SchemaTarget
	 *
	 * @throws UpdateRefusal schema_not_in_register.
	 */
	private function schemaTyped(array $type): SchemaTarget {
		foreach ($this->graph->schemas as $schema) {
			if ($schema->typeIri === ($type['value'] ?? null)) {
				return $schema;
			}
		}

		$detail = 'no schema of the register has type ' . self::label(term: $type);
		throw new UpdateRefusal(refusal: 'schema_not_in_register', iri: $this->iri(), detail: $detail);
	}//end schemaTyped()
}//end class
