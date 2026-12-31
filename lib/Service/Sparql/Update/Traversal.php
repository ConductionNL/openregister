<?php

/**
 * OpenRegister Traversal
 *
 * The state of one walk over a SPARQL update graph: insert or delete, every
 * subject's triples and the blank nodes already followed.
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

/**
 * The state of one walk over a SPARQL update graph.
 *
 * Immutable: following a blank node returns a new walk that remembers it, so
 * a sibling branch of the graph does not see the nodes another branch followed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class Traversal {

	/**
	 * Build the walk.
	 *
	 * @param bool                                               $insert   True for INSERT DATA, false for DELETE DATA.
	 * @param array<string,list<array<int,array<string,mixed>>>> $subjects Every subject's triples in the graph, by term key.
	 * @param array<string,bool>                                 $seen     Blank nodes already followed, by term key.
	 */
	public function __construct(
		public readonly bool $insert,
		private readonly array $subjects,
		private readonly array $seen=[],
	) {
	}//end __construct()

	/**
	 * Whether a blank node was already followed on this walk.
	 *
	 * @param string $key The node's term key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function hasSeen(string $key): bool {
		return isset($this->seen[$key]);
	}//end hasSeen()

	/**
	 * The walk that has followed one more blank node.
	 *
	 * @param string $key The node's term key.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function follow(string $key): self {
		return new self(insert: $this->insert, subjects: $this->subjects, seen: ($this->seen + [$key => true]));
	}//end follow()

	/**
	 * The same walk as an insert: a list element is built whole before it is appended or pulled.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function asInsert(): self {
		return new self(insert: true, subjects: $this->subjects, seen: $this->seen);
	}//end asInsert()

	/**
	 * The triples whose subject has this term key.
	 *
	 * @param string $key The subject's term key.
	 *
	 * @return list<array<int,array<string,mixed>>>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function triplesOf(string $key): array {
		return ($this->subjects[$key] ?? []);
	}//end triplesOf()
}//end class
