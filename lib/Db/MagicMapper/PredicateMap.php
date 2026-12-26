<?php

/**
 * OpenRegister predicate map
 *
 * The predicates of one schema for one caller: each predicate IRI and the
 * magic-table column it stands for, and back, plus the schema's `rdf:type`.
 * A SPARQL pattern names a property by the same IRI the JSON-LD view shows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Predicate IRI to column and back, for one schema.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
 */
final class PredicateMap {

	/**
	 * The `rdf:type` predicate IRI.
	 *
	 * @var string
	 */
	public const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

	/**
	 * Column by predicate IRI.
	 *
	 * @var array<string, string>
	 */
	private readonly array $columns;

	/**
	 * Predicate IRI by column.
	 *
	 * @var array<string, string>
	 */
	private readonly array $predicates;

	/**
	 * Constructor.
	 *
	 * @param string                $typeIri The schema's class IRI, the object of `rdf:type`.
	 * @param array<string, string> $columns Column by predicate IRI; a column appears once.
	 */
	public function __construct(
		private readonly string $typeIri,
		array $columns,
	) {
		$this->columns    = $columns;
		$this->predicates = array_flip($columns);
	}//end __construct()

	/**
	 * The column a predicate IRI stands for, or null when the schema has no such predicate.
	 *
	 * @param string $predicate The predicate IRI.
	 *
	 * @return string|null The column.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
	 */
	public function column(string $predicate): ?string {
		return ($this->columns[$predicate] ?? null);
	}//end column()

	/**
	 * The predicate IRI of a column, or null when the column has none.
	 *
	 * @param string $column The column.
	 *
	 * @return string|null The predicate IRI.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
	 */
	public function predicate(string $column): ?string {
		return ($this->predicates[$column] ?? null);
	}//end predicate()

	/**
	 * The schema's class IRI: what `rdf:type` maps to.
	 *
	 * @return string The class IRI.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
	 */
	public function typeIri(): string {
		return $this->typeIri;
	}//end typeIri()

	/**
	 * Every predicate IRI and its column, in schema order, metadata last.
	 *
	 * @return array<string, string> Column by predicate IRI.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
	 */
	public function all(): array {
		return $this->columns;
	}//end all()

	/**
	 * This map without the predicates of the given columns.
	 *
	 * @param array<int, string> $columns The columns to drop.
	 *
	 * @return self The narrower map.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.1
	 */
	public function without(array $columns): self {
		return new self(
			typeIri: $this->typeIri,
			columns: array_filter($this->columns, static fn (string $column): bool => in_array($column, $columns, true) === false)
		);
	}//end without()
}//end class
