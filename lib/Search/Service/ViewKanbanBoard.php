<?php

/**
 * ViewKanbanBoard
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Psr\Log\LoggerInterface;

/**
 * A kanban view drawn as a board: one column per value of the grouping
 * property (declared, else discovered from the facets), each with its page of
 * cards. Refuses a board that groups on a property the caller may not read.
 * ViewPresentationService delegates to it.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewKanbanBoard {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects      The object search and facets.
	 * @param SchemaRefInRegister       $schemas      Finds the board's schema inside its register.
	 * @param PropertyAccessInterface   $propertyRbac Whether the caller may see the grouping property's values.
	 * @param LoggerInterface           $logger       Logs a failed value discovery.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly SchemaRefInRegister $schemas,
		private readonly PropertyAccessInterface $propertyRbac,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the kanban board for a view: one column per distinct value of
	 * `groupByField`, cards paginated through the existing object query.
	 *
	 * Column order: `columnOrder` when the view configures one; otherwise
	 * the schema's enum order for `groupByField` when it is an enum
	 * property; otherwise the distinct values observed via the existing
	 * facet/object-query machinery (REQ-VIEW-KANBAN-02).
	 *
	 * @param View $view The kanban view
	 * @param array<string, mixed> $requestParams Request params (_limit/_offset apply per column)
	 *
	 * @return array{viewType: string, groupByField: string, columns: array<int, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException If the view is not a kanban view or its config is incomplete
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function forView(View $view, array $requestParams = []): array {
		$board = new KanbanBoardRun(kanbanConfig: $this->kanbanConfig(view: $view), requestParams: $requestParams);
		$query = $view->getQuery() ?? [];
		$enum = $this->openKanbanGrouping(groupByField: $board->groupByField, query: $query);
		$baseQuery = (new ViewObjectQueries(objects: $this->objects))->baseObjectQuery(query: $query);

		$columnValues = $this->declaredColumnValues(columnOrder: $board->columnOrder, enum: $enum)
			?? $this->discoverDistinctValues(groupByField: $board->groupByField, baseQuery: $baseQuery);

		return [
			'viewType' => 'kanban',
			'groupByField' => $board->groupByField,
			'columns' => $this->kanbanColumns(
				board: $board,
				columnQueries: $board->columnQueries(baseQuery: $baseQuery, columnValues: $columnValues)
			),
		];
	}//end forView()

	/**
	 * Read a kanban view's config, refusing a view that is not a usable kanban board.
	 *
	 * @param View $view The view.
	 *
	 * @return array<string, mixed> The kanban config, with a non-empty string groupByField.
	 *
	 * @throws InvalidArgumentException If the view is not a kanban view or has no groupByField.
	 */
	private function kanbanConfig(View $view): array {
		$presentation = $view->getPresentation();
		$viewType = $presentation['viewType'] ?? 'table';
		if ($viewType !== 'kanban') {
			throw new InvalidArgumentException('View is not a kanban view (viewType is "' . $viewType . '")');
		}

		$kanbanConfig = $presentation['kanban'] ?? [];
		$groupByField = $kanbanConfig['groupByField'] ?? null;
		if (is_string($groupByField) === false || $groupByField === '') {
			throw new InvalidArgumentException('Kanban view is missing kanban.groupByField');
		}

		return $kanbanConfig;
	}//end kanbanConfig()

	/**
	 * Refuse a grouping the caller may not read, then scope the object service
	 * to the board's register and schema.
	 *
	 * @param string               $groupByField The grouping property.
	 * @param array<string, mixed> $query        The view's stored query.
	 *
	 * @return mixed The grouped property's `enum`, if any.
	 *
	 * @throws InvalidArgumentException If the query names no register or schema, or the grouping is not readable.
	 */
	private function openKanbanGrouping(string $groupByField, array $query): mixed {
		$registerRef = $query['registers'][0] ?? null;
		$schemaRef = $query['schemas'][0] ?? null;
		if ($registerRef === null || $schemaRef === null) {
			throw new InvalidArgumentException('Kanban view requires a register and schema in its query');
		}

		// The board's own register first: the same register setSchema() below
		// resolves the slug in, so the grouping and the cards name one schema.
		$schema = $this->schemas->find(schemaRef: $schemaRef, register: $registerRef);
		$this->assertMayGroupOn(schema: $schema, groupByField: $groupByField);

		// Set register/schema context BEFORE any object-query call (including
		// the enum/columnOrder-less fallback, which discovers distinct values
		// via the existing facet machinery and therefore needs the same
		// register/schema scoping as the per-column card queries).
		$this->objects->setRegister(register: $registerRef);
		$this->objects->setSchema(schema: $schemaRef);

		return $schema->getProperties()[$groupByField]['enum'] ?? null;
	}//end openKanbanGrouping()

	/**
	 * Refuse a board that groups on a property the caller may not read.
	 *
	 * @param Schema $schema       The board's schema.
	 * @param string $groupByField The grouping property.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the caller may not see the property's values.
	 */
	private function assertMayGroupOn(Schema $schema, string $groupByField): void {
		// 🔴 A COLUMN HEADING IS A VALUE. This board is one column per DISTINCT
		// VALUE of `groupByField`, so a governed grouping property becomes a row
		// of headings naming every value it holds, to anybody who may open the
		// view. The cards inside the columns are stripped correctly by the
		// render path, which is exactly what makes this hard to notice: the
		// board looks empty and correct while its headings are the leak.
		if ($this->propertyRbac->maySummariseValues(schema: $schema, property: $groupByField) === false) {
			throw new InvalidArgumentException(
				sprintf(
					'This board groups on \'%s\', which you may not read, so it cannot be drawn for you.',
					$groupByField
				)
			);
		}
	}//end assertMayGroupOn()

	/**
	 * Fetch one page of cards per column.
	 *
	 * @param KanbanBoardRun                   $board         The board being built.
	 * @param array<int, array<string, mixed>> $columnQueries The paginated object query of each column.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function kanbanColumns(KanbanBoardRun $board, array $columnQueries): array {
		$columns = [];
		foreach ($columnQueries as $columnQuery) {
			$result = $this->objects->searchObjectsPaginated(query: $columnQuery);

			$columns[] = [
				'value' => $columnQuery[$board->groupByField],
				'cards' => $result['results'] ?? [],
				'total' => $result['total'] ?? count($result['results'] ?? []),
				'limit' => $board->limit,
				'offset' => $board->offset,
			];
		}

		return $columns;
	}//end kanbanColumns()

	/**
	 * The declared column values of a kanban board, or null when none are declared.
	 *
	 * Precedence: explicit `columnOrder` > schema enum order. Without either
	 * the caller discovers the distinct observed values (via the existing
	 * facet/object-query machinery, never by loading the whole table).
	 *
	 * @param array|null $columnOrder Explicit column order, if configured
	 * @param mixed      $enum        The grouped property's `enum`, if any
	 *
	 * @return array<int, mixed>|null The ordered column values, or null when none are declared
	 */
	private function declaredColumnValues(array|null $columnOrder, mixed $enum): array|null {
		if ($columnOrder !== null && empty($columnOrder) === false) {
			return array_values($columnOrder);
		}

		if (is_array($enum) === true && empty($enum) === false) {
			return array_values($enum);
		}

		return null;
	}//end declaredColumnValues()

	/**
	 * Discover the distinct observed values of a field via the existing
	 * facet machinery (never a bespoke "SELECT DISTINCT" query, and never a
	 * full-table scan — facets are computed over the existing search index).
	 *
	 * @param string $groupByField The property to discover distinct values for
	 * @param array<string, mixed> $baseQuery Base object query (filters/sort) to scope discovery
	 *
	 * @return array<int, mixed> The distinct observed values
	 */
	private function discoverDistinctValues(string $groupByField, array $baseQuery): array {
		try {
			$facetQuery = $baseQuery;
			$facetQuery['_facets'] = [$groupByField => ['type' => 'terms']];
			$facets = $this->objects->getFacetsForObjects(query: $facetQuery);
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[ViewPresentationService] Failed to discover distinct kanban column values: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'groupByField' => $groupByField]
			);
			return [];
		}

		return $this->bucketValues(facets: $facets, groupByField: $groupByField);
	}//end discoverDistinctValues()

	/**
	 * The non-null bucket values (or keys) of one field's terms facet.
	 *
	 * @param array<string, mixed> $facets       The facets answer.
	 * @param string               $groupByField The faceted field.
	 *
	 * @return array<int, mixed>
	 */
	private function bucketValues(array $facets, string $groupByField): array {
		$buckets = $facets['facets'][$groupByField]['data']['buckets'] ?? $facets['facets'][$groupByField]['buckets'] ?? [];
		$values = array_map(static fn ($bucket) => $bucket['value'] ?? $bucket['key'] ?? null, $buckets);

		return array_values(array_filter($values, static fn ($value) => $value !== null));
	}//end bucketValues()
}//end class
