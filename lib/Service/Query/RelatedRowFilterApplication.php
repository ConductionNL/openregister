<?php

/**
 * Narrows a query by its related-row filter blocks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;

/**
 * Narrows a query by every `_related`, `_referenced` and `_ref` block it carries.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowFilterApplication {

	/**
	 * The block reader.
	 *
	 * @var RelatedRowFilterReading
	 */
	private readonly RelatedRowFilterReading $reading;

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowSqlParts           $sql       The SQL a block adds.
	 * @param RelatedRowReferenceFollowing $following The schema lookups and the related-row read check.
	 */
	public function __construct(
		private readonly RelatedRowSqlParts $sql,
		private readonly RelatedRowReferenceFollowing $following,
	) {
		$this->reading = new RelatedRowFilterReading(names: $following->names, following: $following);
	}//end __construct()

	/**
	 * Narrow a query by every `_related` block it carries.
	 *
	 * Does nothing at all when there is no `_related` key, so every existing
	 * call site is unaffected.
	 *
	 * A `_ref` block (query-filter-through-a-reference) is read against the
	 * queried schema's own reference properties and becomes the same forward
	 * filter a `_referenced` block makes, so it runs through the same EXISTS
	 * clause under the referenced schema's own access predicate.
	 *
	 * @param RelatedRowFilterTarget $target The query being built, the register the related rows live in and the
	 *                                       organisation scope of a related table.
	 * @param RelatedRowFilterRequest $request The request query and the schema `_ref` blocks are read against.
	 *
	 * The outer object row is joined as `OUTER_ALIAS`, the alias the list path gives it.
	 *
	 * @return int How many clauses were applied.
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is malformed or names an unresolvable schema.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function apply(RelatedRowFilterTarget $target, RelatedRowFilterRequest $request): int {
		$filters = array_merge(
			$this->refusedAsCallerMistake(read: fn (): array => $this->reading->filtersIn(query: $request->query)),
			$this->reading->referenceFiltersIn(query: $request->query, queried: new QueriedSchema(schema: $request->schema, register: $target->register))
		);
		if ($filters === []) {
			return 0;
		}

		$run = $this->sql->applyRun(target: $target);
		$this->refusedAsCallerMistake(read: fn (): array => $this->applyEach(run: $run, filters: $filters));

		return $run->applied;
	}//end apply()

	/**
	 * The request the filters are read from: its query and the schema `_ref` blocks are read against.
	 *
	 * @param array<mixed> $query  The request query.
	 * @param mixed        $schema The schema being queried (a Schema), or null.
	 *
	 * @return RelatedRowFilterRequest The request to hand to {@see apply()}.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function request(array $query, mixed $schema=null): RelatedRowFilterRequest {
		return new RelatedRowFilterRequest(query: $query, schema: $schema);
	}//end request()

	/**
	 * Apply every filter to the run's query.
	 *
	 * @param RelatedRowApplyRun           $run     The query, its register and the engine.
	 * @param array<int, RelatedRowFilter> $filters The filters.
	 *
	 * @return array<int, RelatedRowFilter> The filters applied.
	 */
	private function applyEach(RelatedRowApplyRun $run, array $filters): array {
		foreach ($filters as $filter) {
			$this->applyOne(run: $run, filter: $filter);
		}

		return $filters;
	}//end applyEach()

	/**
	 * Run one step of reading or applying `_related` / `_referenced` blocks, refusing a block the caller wrote wrongly.
	 *
	 * A malformed block, or one naming a schema that cannot be resolved (or two
	 * schemas answering the name), is the caller's mistake, the same as a bad
	 * `_ref` block: it is refused as a {@see RelatedRowFilterNotSupportedException},
	 * which the API answers with HTTP 400 naming the part, rather than escaping
	 * as a 500. A refusal that already has its own 400 keeps its class.
	 *
	 * @param callable(): array<mixed> $read The step.
	 *
	 * @return array<mixed> What the step returned.
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function refusedAsCallerMistake(callable $read): array {
		try {
			return $read();
		} catch (RelatedRowFilterNotSupportedException | ExplicitRevealQueryException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end refusedAsCallerMistake()

	/**
	 * Narrow the run's query by one block: no row at all when its table does not exist yet.
	 *
	 * @param RelatedRowApplyRun $run    The query, register, scope and engine, and the count so far.
	 * @param RelatedRowFilter   $filter The block.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the block names a schema that cannot be resolved.
	 */
	private function applyOne(RelatedRowApplyRun $run, RelatedRowFilter $filter): void {
		$alias = sprintf('rel%d', $run->applied);
		$run->applied++;
		$schema   = $this->following->names->resolveSchema(name: $filter->schema);
		$register = $this->following->names->registerFor(queried: $run->register, filter: $filter);
		$table    = $this->sql->table(register: $register, schema: $schema);
		$tableName = $this->sql->tableName(table: $table);
		if ($this->sql->matchesNothing(run: $run, table: $table) === true) {
			return;
		}

		$this->following->assertReadable(filter: $filter, schema: $schema);

		$scope = ($run->organisationScopeFor)($schema, $register->getId());
		$source = new RelatedRowSource(schema: $schema, tableName: $tableName, alias: $alias, scope: $scope);
		$this->sql->narrowBy(run: $run, narrowing: $this->sql->narrowing(filter: $filter, source: $source));
	}//end applyOne()
}//end class
