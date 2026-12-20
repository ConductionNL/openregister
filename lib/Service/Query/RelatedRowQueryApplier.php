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

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Support\OrderParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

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
	public const OUTER_ALIAS = 't';

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * The parser, clause and lookups.
	 *
	 * @param RelatedRowLookups $lookups The schema lookup and the register/schema-to-table resolver.
	 * @param IDBConnection     $db      The connection, read for its platform.
	 * @param LoggerInterface   $logger  The logger.
	 * @param RelatedRowAccess  $access  The access rules for the related rows (row predicate, property read
	 *                                   rule, organisation boundary).
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly RelatedRowAccess $access,
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;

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
		return $this->access->mayReadProperty(schema: $schema, property: $property);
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
		if ($this->readRulesApply(query: $query, schema: $schema) === false) {
			return;
		}

		$order = (new OrderParameter(order: ($query['_order'] ?? [])))->fields();
		foreach (self::filteredOrSorted(query: $query, order: $order, schema: $schema) as $name) {
			if ($this->withholds(schema: $schema, property: $name, query: $query, order: $order) === true) {
				throw new ExplicitRevealQueryException(
					message: sprintf('\'%s\' cannot be filtered or sorted on.', $name)
				);
			}
		}
	}//end refuseUnreadableFilterOrSort()

	/**
	 * The schema's properties a query filters or sorts on, in the schema's order.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param array<mixed> $order  The sort fields of the query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return list<string>
	 */
	private static function filteredOrSorted(array $query, array $order, Schema $schema): array {
		$names = [];
		foreach (array_keys($schema->getProperties()) as $name) {
			$name = (string)$name;
			if (array_key_exists($name, $query) === true || array_key_exists($name, $order) === true) {
				$names[] = $name;
			}
		}

		return $names;
	}//end filteredOrSorted()

	/**
	 * Whether a query is asked about property read rules: RBAC is on, it is no system operation and the schema has such rules.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return bool
	 */
	private function readRulesApply(array $query, Schema $schema): bool {
		return self::rbacOff(value: ($query['_rbac'] ?? true)) === false
			&& ($this->systemScope ?? new SystemOperationContext())->isActive() === false
			&& (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === true;
	}//end readRulesApply()

	/**
	 * Whether a filter or sort on a property would reveal what its read rule withholds from the caller.
	 *
	 * @param Schema       $schema   The schema being searched.
	 * @param string       $property The property the query names.
	 * @param array<mixed> $query    The search query.
	 * @param array<mixed> $order    The sort fields of the query.
	 *
	 * @return bool True when the query must be refused.
	 */
	private function withholds(Schema $schema, string $property, array $query, array $order): bool {
		if ($this->mayReadProperty(schema: $schema, property: $property) === true) {
			return false;
		}

		return array_key_exists($property, $order) === true
			|| $this->access->mayFilterOnValue(schema: $schema, property: $property, query: $query) === false;
	}//end withholds()

	/**
	 * Whether a query's `_rbac` value switches RBAC off: false, 'false', '0' or 0.
	 *
	 * @param mixed $value The `_rbac` value.
	 *
	 * @return bool
	 */
	private static function rbacOff(mixed $value): bool {
		return in_array($value, [false, 'false', '0', 0], true);
	}//end rbacOff()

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
		$filters = array_merge(
			$this->refusedAsCallerMistake(read: fn (): array => $this->filtersIn(query: $query)),
			$this->referenceFiltersIn(query: $query, schema: $schema, register: $target->register)
		);
		if ($filters === []) {
			return 0;
		}

		$run = $this->applyRun(target: $target);
		$this->refusedAsCallerMistake(read: fn (): array => $this->applyEach(run: $run, filters: $filters));

		return $run->applied;
	}//end apply()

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
		$referenced = $this->referencedSchema(reference: $reference);
		$filter     = $this->forwardFilter(reference: $reference, referenced: $referenced);
		if ($this->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			return null;
		}

		$run      = $this->applyRun(target: $target);
		$register = $this->registerFor(run: $run, filter: $filter);
		if ($this->matchesNothing(run: $run, schema: $referenced, register: $register) === true) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: 'rf0', joinType: 'innerJoin');
		return $this->joinReferenced(run: $run, join: self::joinTarget(target: $target, register: $register), how: $how);
	}//end joinReferenceForFacet()

	/**
	 * The outer query, read against the register the referenced row lives in.
	 *
	 * @param RelatedRowFilterTarget $target   The outer query and its scope resolver.
	 * @param Register               $register The register the referenced row lives in.
	 *
	 * @return RelatedRowFilterTarget
	 */
	private static function joinTarget(RelatedRowFilterTarget $target, Register $register): RelatedRowFilterTarget {
		return new RelatedRowFilterTarget(qb: $target->qb, register: $register, organisationScopeFor: $target->organisationScopeFor);
	}//end joinTarget()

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
		$key = sprintf('_order[%s.%s]', $reference->property, $reference->field);
		[$referenced, $filter] = $this->followedForOrder(reference: $reference, key: $key);

		$run      = $this->applyRun(target: $target);
		$register = self::refusedForOrder(key: $key, read: fn (): Register => $this->registerFor(run: $run, filter: $filter));

		// No table yet: no referenced row exists, so every object sorts as empty.
		// Unlike a filter, an order never narrows the list.
		if ($this->lookups->tableHandler->existsTableForRegisterSchema(register: $register, schema: $referenced) === false) {
			return 'NULL';
		}

		$how = new ReferencedRowJoin(filter: $filter, referenced: $referenced, alias: $alias, joinType: 'leftJoin');
		return $this->joinReferenced(run: $run, join: self::joinTarget(target: $target, register: $register), how: $how);
	}//end joinReferenceForOrder()

	/**
	 * The referenced schema and forward filter an order follows, refused when the order cannot follow them.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 * @param string          $key       The order key, as the refusal names it.
	 *
	 * @return array{0: Schema, 1: RelatedRowFilter}
	 *
	 * @throws RelatedRowFilterNotSupportedException When the property holds a list or may not be read.
	 */
	private function followedForOrder(ReferencedField $reference, string $key): array {
		$referenced = $this->orderedSchema(reference: $reference, key: $key);
		$filter     = $this->forwardFilter(reference: $reference, referenced: $referenced);
		if ($filter->throughList === true) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: \'%s\' holds a list of references.', $key, $reference->property)
			);
		}

		if ($this->mayFollow(reference: $reference, filter: $filter, referenced: $referenced) === false) {
			throw new RelatedRowFilterNotSupportedException(message: sprintf('%s cannot be ordered on.', $key));
		}

		return [$referenced, $filter];
	}//end followedForOrder()

	/**
	 * Read the register an order follows into, refusing an unusable one as the order key's mistake.
	 *
	 * @param string             $key  The order key, as the refusal names it.
	 * @param callable(): Register $read Reads the register.
	 *
	 * @return Register
	 *
	 * @throws RelatedRowFilterNotSupportedException When the register cannot be found.
	 */
	private static function refusedForOrder(string $key, callable $read): Register {
		try {
			return $read();
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: %s', $key, $e->getMessage()),
				code: 0,
				previous: $e
			);
		}
	}//end refusedForOrder()

	/**
	 * The schema a reference property points to, checked to declare the field.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 */
	private function referencedSchema(ReferencedField $reference): Schema {
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->findSchema(name: $name));

		return $parser->facetTarget(property: $reference->property, field: $reference->field, schema: $reference->schema);
	}//end referencedSchema()

	/**
	 * The referenced schema of an order key, refused under the order key's own name.
	 *
	 * @param ReferencedField $reference The queried schema, the reference property and the referenced field.
	 * @param string          $key       The order key, `_order[<property>.<field>]`.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws RelatedRowFilterNotSupportedException When the property or field is unusable.
	 */
	private function orderedSchema(ReferencedField $reference, string $key): Schema {
		try {
			return $this->referencedSchema(reference: $reference);
		} catch (InvalidArgumentException $e) {
			// The parser names the facet key it was written for; name the order key instead.
			$reason = (string)preg_replace('/^_facets\[[^\]]*\]\[[^\]]*\]:? */', '', $e->getMessage());
			throw new RelatedRowFilterNotSupportedException(
				message: sprintf('%s cannot be ordered on: %s', $key, $reason),
				code: 0,
				previous: $e
			);
		}
	}//end orderedSchema()

	/**
	 * The forward filter naming the referenced field, shaped for the reference property.
	 *
	 * @param ReferencedField $reference  The queried schema, the reference property and the referenced field.
	 * @param Schema          $referenced The referenced schema.
	 *
	 * @return RelatedRowFilter
	 */
	private function forwardFilter(ReferencedField $reference, Schema $referenced): RelatedRowFilter {
		return $this->shapedForProperty(
			schema: $reference->schema,
			filter: new RelatedRowFilter(
				schema: (string)$referenced->getId(),
				foreignKey: $reference->property,
				conditions: [['field' => $reference->field, 'operator' => 'eq', 'value' => null]],
				direction: RelatedRowFilter::DIRECTION_FORWARD
			)
		);
	}//end forwardFilter()

	/**
	 * Whether the caller may read the reference property and the referenced field.
	 *
	 * @param ReferencedField  $reference  The queried schema and the reference property.
	 * @param RelatedRowFilter $filter     The forward filter naming the field.
	 * @param Schema           $referenced The referenced schema.
	 *
	 * @return bool
	 */
	private function mayFollow(ReferencedField $reference, RelatedRowFilter $filter, Schema $referenced): bool {
		return $this->mayReadProperty(schema: $reference->schema, property: $reference->property) === true
			&& $this->mayFacetOn(filter: $filter, schema: $referenced) === true;
	}//end mayFollow()

	/**
	 * The query and the engine a join onto the outer query runs with.
	 *
	 * @param RelatedRowFilterTarget $target The outer query, its register and scope resolver.
	 *
	 * @return RelatedRowApplyRun
	 */
	private function applyRun(RelatedRowFilterTarget $target): RelatedRowApplyRun {
		return new RelatedRowApplyRun(
			qb: $target->qb,
			register: $target->register,
			organisationScopeFor: $target->organisationScopeFor,
			engine: (new RelatedRowExistsClause())->engineFor(db: $this->db, logger: $this->logger)
		);
	}//end applyRun()

	/**
	 * Join the referenced row of a forward filter onto the outer query and name its field.
	 *
	 * @param RelatedRowApplyRun     $run  The query and engine.
	 * @param RelatedRowFilterTarget $join The query and the register the referenced row lives in.
	 * @param ReferencedRowJoin      $how  The forward filter, the referenced schema, the alias and the join type.
	 *
	 * @return string The SQL expression of the filter's field on the joined row.
	 */
	private function joinReferenced(RelatedRowApplyRun $run, RelatedRowFilterTarget $join, ReferencedRowJoin $how): string {
		$source   = $this->referencedSource(join: $join, how: $how);
		$subquery = $this->subquery(run: $run, source: $source);
		$clause   = new RelatedRowExistsClause();
		$joinOn   = $clause->joinOn(filter: $how->filter, subquery: $subquery);
		foreach ($joinOn['parameters'] as $name => $value) {
			$join->qb->setParameter($name, $value);
		}

		match ($how->joinType) {
			'leftJoin' => $join->qb->leftJoin(self::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
			default => $join->qb->innerJoin(self::OUTER_ALIAS, $source->tableName, $source->alias, $joinOn['sql']),
		};

		return $clause->innerFieldExpression(subquery: $subquery, field: $how->filter->conditions[0]['field']);
	}//end joinReferenced()

	/**
	 * The referenced row's table, alias and organisation scope.
	 *
	 * @param RelatedRowFilterTarget $join The query and the register the referenced row lives in.
	 * @param ReferencedRowJoin      $how  The referenced schema and the alias.
	 *
	 * @return RelatedRowSource
	 */
	private function referencedSource(RelatedRowFilterTarget $join, ReferencedRowJoin $how): RelatedRowSource {
		$register = $join->register;
		return new RelatedRowSource(
			schema: $how->referenced,
			tableName: $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $how->referenced),
			alias: $how->alias,
			scope: ($join->organisationScopeFor)($how->referenced, $register->getId())
		);
	}//end referencedSource()

	/**
	 * Whether the caller may count the referenced objects by the filter's field.
	 *
	 * @param RelatedRowFilter $filter The forward filter naming the field.
	 * @param Schema           $schema The referenced schema.
	 *
	 * @return bool
	 */
	private function mayFacetOn(RelatedRowFilter $filter, Schema $schema): bool {
		try {
			$this->access->assertReadable(filter: $filter, schema: $schema);
		} catch (InvalidArgumentException $e) {
			// ExplicitRevealQueryException is one too: a value shown only on request is not counted.
			return false;
		}

		return true;
	}//end mayFacetOn()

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
		$schema   = $this->resolveSchema(name: $filter->schema);
		$register = $this->registerFor(run: $run, filter: $filter);
		$relatedTable = $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $schema);

		if ($this->matchesNothing(run: $run, schema: $schema, register: $register) === true) {
			return;
		}

		$this->access->assertReadable(filter: $filter, schema: $schema);

		$scope  = ($run->organisationScopeFor)($schema, $register->getId());
		$source = new RelatedRowSource(schema: $schema, tableName: $relatedTable, alias: $alias, scope: $scope);
		$rendered = (new RelatedRowExistsClause())->render(filter: $filter, subquery: $this->subquery(run: $run, source: $source));
		$this->addClause(qb: $run->qb, rendered: $rendered);
	}//end applyOne()

	/**
	 * Narrow the run's query to no row when the schema has no table in the register yet.
	 *
	 * A schema that has never stored an object has no table yet, so no row can
	 * match. Same answer the list path gives for a missing table.
	 *
	 * @param RelatedRowApplyRun $run      The query.
	 * @param Schema             $schema   The related schema.
	 * @param Register           $register The register the related schema is read in.
	 *
	 * @return bool True when the query was narrowed to nothing.
	 */
	private function matchesNothing(RelatedRowApplyRun $run, Schema $schema, Register $register): bool {
		if ($this->lookups->tableHandler->existsTableForRegisterSchema(register: $register, schema: $schema) === true) {
			return false;
		}

		$run->qb->andWhere($run->qb->createFunction('1 = 0'));
		return true;
	}//end matchesNothing()

	/**
	 * The EXISTS subquery over one related table, under that table's own access predicate.
	 *
	 * @param RelatedRowApplyRun $run    The query and engine.
	 * @param RelatedRowSource   $source The related schema, its table, its alias and its organisation scope.
	 *
	 * @return RelatedRowSubquery
	 */
	private function subquery(RelatedRowApplyRun $run, RelatedRowSource $source): RelatedRowSubquery {
		$target = new RelatedRowSqlTarget(
			engine: $run->engine,
			// Raw SQL gets no automatic table prefix; Nextcloud's connection
			// replaces `*PREFIX*` with the instance's (`oc_` by default).
			table: '*PREFIX*'.$source->tableName,
			outerAlias: self::OUTER_ALIAS,
			storage: RelatedRowExistsClause::STORAGE_COLUMNS
		);

		// 🔴 THE ACCESS PREDICATE FOR THE RELATED SCHEMA, NOT THE OUTER ONE.
		// The two schemas have different authorization blocks, and reusing the
		// outer query's predicate would decide who may read case properties by
		// asking who may read cases.
		$inner = new RelatedRowInnerRow(
			alias: $source->alias,
			accessPredicate: $this->access->predicate(qb: $run->qb, source: $source),
			parameterPrefix: $source->alias
		);

		return new RelatedRowSubquery(target: $target, inner: $inner);
	}//end subquery()

	/**
	 * Every `_related` and `_referenced` block in a query, inverse ones first.
	 *
	 * @param array<mixed> $query The request query.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * @throws InvalidArgumentException When a block is malformed.
	 */
	private function filtersIn(array $query): array {
		$filters = [];
		if (array_key_exists(RelatedRowFilterParser::KEY, $query) === true) {
			$filters = (new RelatedRowFilterParser())->parse($query);
		}

		if (array_key_exists(RelatedRowFilterParser::FORWARD_KEY, $query) === true) {
			$filters = array_merge(
				$filters,
				(new RelatedRowFilterParser(key: RelatedRowFilterParser::FORWARD_KEY))->parse($query)
			);
		}

		return $filters;
	}//end filtersIn()

	/**
	 * Every `_ref` block in a query, read against the queried schema.
	 *
	 * @param array<mixed>  $query    The request query.
	 * @param Schema|null   $schema   The schema being queried.
	 * @param Register|null $register The register the query runs in; a `$ref` slug resolves among its schemas first.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * A block the caller wrote wrongly (an unknown property or field, an unknown
	 * operator, a register that cannot be found) is the caller's mistake, so it is
	 * refused as a {@see RelatedRowFilterNotSupportedException}, which the API
	 * answers with HTTP 400 naming the part; any other failure stays what it is.
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable, or there is no schema to read it against.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function referenceFiltersIn(array $query, ?Schema $schema, ?Register $register = null): array {
		if (array_key_exists(ReferenceFilterParser::KEY, $query) === false) {
			return [];
		}

		$schema = self::schemaToReadAgainst(schema: $schema);
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->findSchema(name: $name, register: $register));
		try {
			return $this->shapedForProperties(schema: $schema, filters: $parser->parse(query: $query, schema: $schema));
		} catch (RelatedRowFilterNotSupportedException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end referenceFiltersIn()

	/**
	 * The queried schema a `_ref` block is read against, refused when there is none.
	 *
	 * Refuse rather than drop: without the queried schema the block cannot
	 * be read, and answering without it would return the unfiltered set.
	 *
	 * @param Schema|null $schema The schema being queried.
	 *
	 * @return Schema
	 *
	 * @throws RelatedRowFilterNotSupportedException When there is no schema.
	 */
	private static function schemaToReadAgainst(?Schema $schema): Schema {
		if ($schema === null) {
			throw new RelatedRowFilterNotSupportedException(
				message: ReferenceFilterParser::KEY . ' filters need the schema being queried; narrow the query to one schema.'
			);
		}

		return $schema;
	}//end schemaToReadAgainst()

	/**
	 * Every filter shaped by its reference property.
	 *
	 * @param Schema                       $schema  The schema being queried.
	 * @param array<int, RelatedRowFilter> $filters The forward filters of the `_ref` blocks.
	 *
	 * @return array<int, RelatedRowFilter>
	 */
	private function shapedForProperties(Schema $schema, array $filters): array {
		return array_map(
			fn (RelatedRowFilter $filter): RelatedRowFilter => $this->shapedForProperty(schema: $schema, filter: $filter),
			$filters
		);
	}//end shapedForProperties()

	/**
	 * The filter shaped by its reference property: through the list, and in the register it names.
	 *
	 * A property holding one uuid joins by equality; a property holding a list
	 * joins by JSON containment, so the object matches when ANY referenced
	 * object in its list satisfies every condition of the block. A property
	 * naming a `register` reads the referenced schema there (D-4); without one
	 * the referenced schema is read in the queried register.
	 *
	 * @param Schema           $schema The schema being queried.
	 * @param RelatedRowFilter $filter The forward filter of one `_ref` block.
	 *
	 * @return RelatedRowFilter
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function shapedForProperty(Schema $schema, RelatedRowFilter $filter): RelatedRowFilter {
		$config = ($schema->getProperties()[$filter->foreignKey] ?? []);
		if (is_array($config) === false) {
			return $filter;
		}

		return new RelatedRowFilter(
			schema: $filter->schema,
			foreignKey: $filter->foreignKey,
			conditions: $filter->conditions,
			direction: $filter->direction,
			throughList: (($config['type'] ?? null) === 'array'),
			register: ReferenceRegister::of(config: $config)
		);
	}//end shapedForProperty()

	/**
	 * The register a filter's related schema is read in: the one it names, else the queried one.
	 *
	 * 🔴 A REGISTER THAT CANNOT BE FOUND IS REFUSED, NOT REPLACED BY THE QUERIED
	 * ONE. Reading the queried register instead would look the referenced
	 * schema up in a table it does not live in and answer "nothing matches" to
	 * a question that was never asked.
	 *
	 * @param RelatedRowApplyRun $run    The query and the queried register.
	 * @param RelatedRowFilter   $filter The filter.
	 *
	 * @return Register The register.
	 *
	 * @throws InvalidArgumentException When the named register cannot be found.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function registerFor(RelatedRowApplyRun $run, RelatedRowFilter $filter): Register {
		$named = $filter->register;
		if ($named === null || $named === (string)$run->register->getId()) {
			return $run->register;
		}

		$register = $this->namedRegister(named: $named);
		if ($register !== null) {
			return $register;
		}

		throw new InvalidArgumentException(
			sprintf('The register \'%s\' that property \'%s\' references cannot be found.', $named, $filter->foreignKey)
		);
	}//end registerFor()

	/**
	 * The register a reference property names, or null when it cannot be found.
	 *
	 * @param string $named The register's id, uuid or slug.
	 *
	 * @return Register|null
	 */
	private function namedRegister(string $named): ?Register {
		$mapper = $this->lookups->registerMapper;
		if ($mapper === null) {
			return self::registerOfId(id: $named);
		}

		try {
			return $mapper->find(id: $named);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] The register a reference property names was not found',
				context: ['register' => $named, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end namedRegister()

	/**
	 * A register standing for a numeric id when there is no mapper to look it up, or null for any other name.
	 *
	 * @param string $id The name.
	 *
	 * @return Register|null
	 */
	private static function registerOfId(string $id): ?Register {
		if (ctype_digit($id) === false) {
			return null;
		}

		$register = new Register();
		$register->setId((int)$id);
		return $register;
	}//end registerOfId()

	/**
	 * The schema a reference property's `$ref` names (slug, id or uuid), or null when none.
	 *
	 * A slug is looked up among the register's own schemas first: slugs are
	 * unique within a register, not across the instance, so the register the
	 * query runs in answers before the instance-wide lookup does.
	 *
	 * @param string        $name     The identifier.
	 * @param Register|null $register The register the query runs in.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function findSchema(string $name, ?Register $register = null): ?Schema {
		$scoped = (new SchemaRefInRegister(schemas: $this->lookups->schemaMapper))->findInRegister(schemaRef: $name, register: $register);
		if ($scoped !== null) {
			return $scoped;
		}

		try {
			return $this->resolveSchema(name: $name);
		} catch (InvalidArgumentException $e) {
			// Not a single slug or a numeric id: try it as a uuid below.
		}

		try {
			return $this->lookups->schemaMapper->find(id: $name);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findSchema()

	/**
	 * Bind a rendered clause's parameters, then narrow the query by it.
	 *
	 * @param IQueryBuilder                                         $qb       The query being built.
	 * @param array{sql: string, parameters: array<string, mixed>} $rendered The clause and its bindings.
	 *
	 * @return void
	 */
	private function addClause(IQueryBuilder $qb, array $rendered): void {
		foreach ($rendered['parameters'] as $name => $value) {
			$qb->setParameter($name, $value);
		}

		$qb->andWhere($qb->createFunction($rendered['sql']));
	}//end addClause()

	/**
	 * Resolve the schema a block names, or refuse the whole query.
	 *
	 * 🔑 A SCHEMA NOBODY CAN NAME IS A REFUSAL, NOT A SKIP. Dropping the block
	 * would answer the unfiltered set to a narrow question, which is the exact
	 * failure `RelatedRowFilterParser` was shaped against; making the lookup
	 * lenient here would reintroduce it one layer down.
	 *
	 * @param string $name The schema slug or id from the filter.
	 *
	 * @return Schema The schema.
	 *
	 * @throws InvalidArgumentException When it cannot be resolved.
	 */
	private function resolveSchema(string $name): Schema {
		$schema = ($this->schemaOfSlug(name: $name) ?? $this->schemaOfId(name: $name));
		if ($schema !== null) {
			return $schema;
		}

		throw new InvalidArgumentException(
			sprintf('There is no schema called \'%s\' to filter related rows on.', $name)
		);
	}//end resolveSchema()

	/**
	 * The one schema a slug names, or null when none does.
	 *
	 * @param string $name The schema slug or id from the filter.
	 *
	 * @return Schema|null
	 *
	 * @throws InvalidArgumentException When more than one schema answers the slug.
	 */
	private function schemaOfSlug(string $name): ?Schema {
		$bySlug = $this->lookups->schemaMapper->findBySlug(slug: $name, query: new ListQuery(limit: 2));
		if (count($bySlug) > 1) {
			// Two schemas answering one slug is ambiguous, and picking the first
			// would silently filter against whichever happened to be created
			// first.
			throw new InvalidArgumentException(
				sprintf('More than one schema is called \'%s\', so the related-row filter is ambiguous.', $name)
			);
		}

		return ($bySlug[0] ?? null);
	}//end schemaOfSlug()

	/**
	 * The schema a numeric name is the id of, or null when the name is no id or no schema has it.
	 *
	 * @param string $name The schema slug or id from the filter.
	 *
	 * @return Schema|null
	 */
	private function schemaOfId(string $name): ?Schema {
		if (ctype_digit($name) === false) {
			return null;
		}

		try {
			return $this->lookups->schemaMapper->find(id: (int)$name);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] No schema with that id',
				context: ['name' => $name, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end schemaOfId()
}//end class
