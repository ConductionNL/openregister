<?php

/**
 * OpenRegister ViewPresentationService
 *
 * Backend contract for the kanban and calendar presentations of a saved
 * view: kanban column/card derivation and calendar date-range object
 * queries. Both reuse the existing object search/pagination machinery
 * (ObjectService) — neither introduces new storage or a bespoke write path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Search\Db\View;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Derives kanban board data and calendar date-range results for a view's
 * `presentation` config, over the existing object query/pagination surface.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
 */
class ViewPresentationService {

	/**
	 * The object service, resolved on the first board or calendar read.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Config, identity, base query and grouping of a view's presentation.
	 *
	 * @var ViewPresentationParts
	 */
	private readonly ViewPresentationParts $parts;

	/**
	 * Constructor.
	 *
	 * The object service comes from the container on first use, not here:
	 * every OpenRegister page reads GET /api/views at boot, which builds this
	 * service through ViewsController, and building the object service is
	 * ~7 ms of construction on PHP 8.3. Only the board and calendar reads use it.
	 *
	 * @param SchemaMapperInterface $schemaMapper Schema mapper for enum/property discovery
	 * @param ContainerInterface $container Resolves the object service for the paginated object query
	 * @param LoggerInterface $logger Logger for error tracking
	 * @param PropertyAccessInterface $propertyRbac Judges whether the caller may group on a governed property (Core port).
	 * @param RegisterMapperInterface|null $registerMapper Reads the board's register for a register-scoped schema slug.
	 *
	 * @return void
	 */
	public function __construct(
		SchemaMapperInterface $schemaMapper,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		PropertyAccessInterface $propertyRbac,
		// Last and nullable: reads the board's register so its schema
		// slug resolves inside it. Absent, the lookup is the global one.
		?RegisterMapperInterface $registerMapper = null,
	) {
		$this->parts = (new ViewPresentationParts(schemaMapper: $schemaMapper, propertyRbac: $propertyRbac))
			->inRegisters(registerMapper: $registerMapper);
	}//end __construct()

	/**
	 * The object service for the paginated object query, resolved once.
	 *
	 * @return ObjectOperationsInterface The object service.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->objectService ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * Build the kanban board for a view: one column per distinct value of
	 * `groupByField`, cards paginated through the existing object query.
	 *
	 * Column order: `columnOrder` when the view configures one; otherwise
	 * the schema's enum order for `groupByField` when it is an enum
	 * property; otherwise the distinct values observed via the existing
	 * facet/object-query machinery (REQ-VIEW-KANBAN-02).
	 *
	 * A view that is not a usable kanban board is refused with an
	 * InvalidArgumentException, as is a grouping the caller may not read.
	 *
	 * @param View $view The kanban view
	 * @param array<string, mixed> $requestParams Request params (_limit/_offset apply per column)
	 *
	 * @return array{viewType: string, groupByField: string, columns: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function getKanbanBoard(View $view, array $requestParams = []): array {
		$board = new KanbanBoardRun(kanbanConfig: $this->parts->config(view: $view), requestParams: $requestParams);
		$query = $view->getQuery() ?? [];
		$enum = $this->openKanbanGrouping(groupByField: $board->groupByField, query: $query);
		$baseQuery = $this->parts->baseQuery(query: $query);

		$columnValues = $this->declaredColumnValues(columnOrder: $board->columnOrder, enum: $enum)
			?? $this->discovered(field: $board->groupByField, baseQuery: $baseQuery);

		return [
			'viewType' => 'kanban',
			'groupByField' => $board->groupByField,
			'columns' => $this->kanbanColumns(
				board: $board,
				columnQueries: $board->columnQueries(baseQuery: $baseQuery, columnValues: $columnValues)
			),
		];
	}//end getKanbanBoard()

	/**
	 * Refuse a grouping the caller may not read, then scope the object service
	 * to the board's register and schema.
	 *
	 * @param string               $groupByField The grouping property.
	 * @param array<string, mixed> $query        The view's stored query.
	 *
	 * @return mixed The grouped property's `enum`, if any.
	 *
	 */
	private function openKanbanGrouping(string $groupByField, array $query): mixed {
		[$registerRef, $schemaRef] = $this->parts->scopeOf(query: $query, kind: 'Kanban');

		// The grouping is judged in the board's own register, the register
		// setSchema() below resolves the slug in.
		$enum = $this->parts->enumOf(scope: [$registerRef, $schemaRef], groupByField: $groupByField);

		// Set register/schema context BEFORE any object-query call (including
		// the enum/columnOrder-less fallback, which discovers distinct values
		// via the existing facet machinery and therefore needs the same
		// register/schema scoping as the per-column card queries).
		$this->objects()->setRegister(register: $registerRef);
		$this->objects()->setSchema(schema: $schemaRef);

		return $enum;
	}//end openKanbanGrouping()

	/**
	 * The distinct values the facet machinery observes for the grouping field.
	 *
	 * @param string               $field     The grouping field.
	 * @param array<string, mixed> $baseQuery The base object query.
	 *
	 * @return array<int, mixed>
	 */
	private function discovered(string $field, array $baseQuery): array {
		$discovery = new KanbanColumnDiscovery(objects: $this->objects(), logger: $this->logger);

		return $discovery->values(groupByField: $field, baseQuery: $baseQuery);
	}//end discovered()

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
			$result = $this->objects()->searchObjectsPaginated(query: $columnQuery);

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
	 * Return objects for a calendar view whose `dateField` falls within the
	 * visible range, spanning to `endDateField` when configured
	 * (REQ-VIEW-CAL-04).
	 *
	 * A view that is not a usable calendar is refused with an
	 * InvalidArgumentException.
	 *
	 * @param View          $view  The calendar view
	 * @param CalendarRange $range The visible range, both ends inclusive
	 *
	 * @return array{viewType: string, dateField: string, endDateField: string|null,
	 *     rangeStart: string, rangeEnd: string, objects: array<int, mixed>, total: int}
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
	 */
	public function getCalendarObjects(View $view, CalendarRange $range): array {
		$calendar = $this->parts->calendarSpec(view: $view);
		$baseQuery = $this->calendarBaseQuery(query: ($view->getQuery() ?? []));
		$calendar += ['rangeStart' => $range->start, 'rangeEnd' => $range->end];

		$objectsById = $this->mergeByIdentity(queries: $this->calendarQueries(baseQuery: $baseQuery, calendar: $calendar));

		return ['viewType' => 'calendar'] + $calendar + ['objects' => array_values($objectsById), 'total' => count($objectsById)];
	}//end getCalendarObjects()

	/**
	 * Scope the object service to the calendar view's register and schema, and build its base query.
	 *
	 * @param array<string, mixed> $query The view's stored query.
	 *
	 * @return array<string, mixed> The base object query.
	 *
	 */
	private function calendarBaseQuery(array $query): array {
		[$registerRef, $schemaRef] = $this->parts->scopeOf(query: $query, kind: 'Calendar');

		$this->objects()->setRegister(register: $registerRef);
		$this->objects()->setSchema(schema: $schemaRef);

		return $this->parts->baseQuery(query: $query);
	}//end calendarBaseQuery()

	/**
	 * The calendar's object queries: those starting within the range and,
	 * with an end field, those started at/before the range end and still open
	 * at/after the range start.
	 *
	 * @param array<string, mixed> $baseQuery The base object query.
	 * @param array<string, mixed> $calendar  Date fields and range.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function calendarQueries(array $baseQuery, array $calendar): array {
		$starting = $baseQuery;
		$starting[$calendar['dateField']] = ['gte' => $calendar['rangeStart'], 'lte' => $calendar['rangeEnd']];
		if ($calendar['endDateField'] === null) {
			return [$starting];
		}

		$spanning = $baseQuery;
		$spanning[$calendar['dateField']] = ['lte' => $calendar['rangeEnd']];
		$spanning[$calendar['endDateField']] = ['gte' => $calendar['rangeStart']];

		return [$starting, $spanning];
	}//end calendarQueries()

	/**
	 * Run the queries in order and key their results by object identity; a later result replaces an earlier one.
	 *
	 * @param array<int, array<string, mixed>> $queries The object queries.
	 *
	 * @return array<string, mixed>
	 */
	private function mergeByIdentity(array $queries): array {
		$objectsById = [];
		foreach ($queries as $query) {
			foreach (($this->objects()->searchObjectsPaginated(query: $query)['results'] ?? []) as $object) {
				$objectsById[$this->parts->of(object: $object)] = $object;
			}
		}

		return $objectsById;
	}//end mergeByIdentity()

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
	private function declaredColumnValues(?array $columnOrder, mixed $enum): ?array {
		if ($columnOrder !== null && empty($columnOrder) === false) {
			return array_values($columnOrder);
		}

		if (is_array($enum) === true && empty($enum) === false) {
			return array_values($enum);
		}

		return null;
	}//end declaredColumnValues()
}//end class
