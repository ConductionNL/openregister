<?php

/**
 * Applies `_related` filters to a search query.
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

<<<<<<< HEAD
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
=======
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
>>>>>>> origin/main
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The one place a `_related` filter becomes SQL on a real query.
 *
 * 🔴 THIS IS THE CALLER THE CLAUSE DID NOT HAVE. `RelatedRowFilterParser` and
 * `RelatedRowExistsClause` were both correct and both unreachable, and a filter
 * with no caller is the same shape as no filter: the query runs, it answers the
 * UNFILTERED set, and nothing anywhere says the narrowing was dropped.
 *
 * 🔑 IT REFUSES RATHER THAN DROPS, ALL THE WAY DOWN. The parser already throws
 * on a malformed block. This adds the two refusals only a live lookup can make:
 * a schema nobody can name, and a schema the caller may not read at all. Both
 * end the query. Skipping either would widen the answer, and wider is the
 * direction that discloses.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class RelatedRowQueryApplier {

	/**
	 * The alias the list path gives the outer object row, which every clause joins to.
	 */
<<<<<<< HEAD
	public const OUTER_ALIAS = RelatedRowSql::OUTER_ALIAS;

	/**
	 * The filter reader, clause writer, joiner and read refusal (RelatedRowQueryParts).
	 *
	 * @var RelatedRowQueryParts
	 */
	private readonly RelatedRowQueryParts $parts;
=======
	public const OUTER_ALIAS = RelatedRowSqlParts::OUTER_ALIAS;

	/**
	 * The collaborators the work is handed to.
	 *
	 * @var RelatedRowParts
	 */
	private readonly RelatedRowParts $parts;
>>>>>>> origin/main

	/**
	 * The parser, clause and lookups.
	 *
	 * @param RelatedRowLookups $lookups The schema lookup and the register/schema-to-table resolver.
	 * @param IDBConnection     $db      The connection, read for its platform.
	 * @param LoggerInterface   $logger  The logger.
	 * @param RelatedRowAccess  $access  The access rules for the related rows (row predicate, property read
	 *                                   rule, organisation boundary).
	 */
	public function __construct(
		RelatedRowLookups $lookups,
		IDBConnection $db,
		LoggerInterface $logger,
<<<<<<< HEAD
		private readonly RelatedRowAccess $access,
	) {
		$this->parts = new RelatedRowQueryParts(lookups: $lookups, db: $db, logger: $logger, access: $access);
=======
		RelatedRowAccess $access,
	) {
		$this->parts = new RelatedRowParts(lookups: $lookups, access: $access, db: $db, logger: $logger);
>>>>>>> origin/main
	}//end __construct()

	/**
	 * Whether the caller may read a property, for a filter that names it (nested-path filters on the outer table).
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return bool False when it is withheld.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	public function mayReadProperty(Schema $schema, string $property): bool {
		return $this->parts->refusal->mayReadProperty(schema: $schema, property: $property);
	}//end mayReadProperty()

	/**
	 * Refuse a top-level filter or sort on a property the caller may not read.
	 *
	 * Which rows match, and in which order, would answer what the property read
	 * rule withholds. A query with RBAC off, or a system operation, is not asked.
	 * An exact filter on a value the rule would show the caller on every matching
	 * row (a player's own uid on `ownerUid`) is admitted; a sort never is.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return void
	 *
	 * @throws ExplicitRevealQueryException When the query filters or sorts on such a property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	public function refuseUnreadableFilterOrSort(array $query, Schema $schema): void {
<<<<<<< HEAD
		$this->parts->refusal->refuse(query: $query, schema: $schema);
=======
		$this->parts->refusal->refuseUnreadableFilterOrSort(query: $query, schema: $schema);
>>>>>>> origin/main
	}//end refuseUnreadableFilterOrSort()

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
	 * @param array<mixed>           $query  The request query.
	 * @param Schema|null            $schema The schema being queried, which `_ref` blocks are read against.
	 *
	 * The outer object row is joined as `OUTER_ALIAS`, the alias the list path gives it.
	 *
	 * @return int How many clauses were applied.
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is malformed or names an unresolvable schema.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function apply(RelatedRowFilterTarget $target, array $query, ?Schema $schema = null): int {
<<<<<<< HEAD
		$filters = array_merge(
			$this->refusedAsCallerMistake(read: fn (): array => $this->parts->filters->filtersIn(query: $query)),
			$this->parts->filters->referenceFiltersIn(query: $query, schema: $schema, register: $target->register)
		);
		if ($filters === []) {
			return 0;
		}

		$run = $this->parts->sql->applyRun(target: $target);
		$this->refusedAsCallerMistake(read: fn (): array => $this->parts->writer->applyAll(run: $run, filters: $filters));

		return $run->applied;
	}//end apply()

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
	private function refusedAsCallerMistake(callable $read): array {
		try {
			return $read();
		} catch (RelatedRowFilterNotSupportedException | ExplicitRevealQueryException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end refusedAsCallerMistake()

	/**
=======
		$filters = $this->parts->filters;

		return $filters->apply(target: $target, request: $filters->request(query: $query, schema: $schema));
	}//end apply()

	/**
>>>>>>> origin/main
	 * Join the object a reference property points to, for a facet over one of its fields.
	 *
	 * `_facets[_ref][<property>][<field>]` counts the queried objects per value
	 * of `<field>` on the object `<property>` points to. The referenced row is
	 * INNER JOINed under the same join, soft-delete exclusion, access predicate
	 * and organisation scope a `_ref` filter's EXISTS clause carries, so a
	 * referenced object the caller may not read adds no bucket and no count.
	 *
	 * Refuses (HTTP 400) what the filter refuses. A reference property or field
	 * the caller may not read returns null, and the facet is omitted, the way
	 * a facet over an unreadable property of the queried schema is.
	 *
	 * @param RelatedRowFilterTarget $target    The outer query (aliased `t`), its register and scope resolver.
	 * @param ReferencedField        $reference The queried schema, the reference property and the referenced field.
	 *
	 * @return string|null The SQL expression of the referenced field to group by, or null to omit the facet.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function joinReferenceForFacet(RelatedRowFilterTarget $target, ReferencedField $reference): ?string {
<<<<<<< HEAD
		return $this->parts->joiner->joinReferenceForFacet(target: $target, reference: $reference);
=======
		return $this->parts->references->joinReferenceForFacet(target: $target, reference: $reference);
>>>>>>> origin/main
	}//end joinReferenceForFacet()

	/**
	 * Join the object a reference property points to, for an order on one of its fields.
	 *
	 * `_order[<property>.<field>]` orders the queried objects by `<field>` of the
	 * object `<property>` points to, the way `_extend` reads it. The referenced
	 * row is LEFT JOINed under the same join, soft-delete exclusion, access
	 * predicate and organisation scope as a facet over it, so an object whose
	 * reference is empty, gone or unreadable stays in the list and sorts as if
	 * the field were empty.
	 *
	 * 🔴 REFUSE, DO NOT IGNORE (#3676). A dotted key the order cannot follow
	 * used to be skipped: a 200, the full set, in an arbitrary order, and a sort
	 * control that did nothing. It is now a 400 naming the key: a property that
	 * is no single reference, a field the referenced schema does not declare,
	 * or a property or field the caller may not read.
	 *
	 * @param RelatedRowFilterTarget $target    The outer query (aliased `t`), its register and scope resolver.
	 * @param ReferencedField        $reference The queried schema, the reference property and the referenced field.
	 * @param string                 $alias     The alias of the joined row, unique within the query.
	 *
	 * @return string The SQL expression of the referenced field to order by.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the order cannot follow the key.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-field-of-a-referenced-object
	 */
	public function joinReferenceForOrder(RelatedRowFilterTarget $target, ReferencedField $reference, string $alias): string {
<<<<<<< HEAD
		return $this->parts->joiner->joinReferenceForOrder(target: $target, reference: $reference, alias: $alias);
=======
		$references = $this->parts->references;

		return $references->joinReferenceForOrder(target: $target, order: $references->order(reference: $reference, alias: $alias));
>>>>>>> origin/main
	}//end joinReferenceForOrder()
}//end class
