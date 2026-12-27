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

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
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
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly PropertyAccessInterface $propertyRbac,
		// Last and nullable: reads the board's register so its schema
		// slug resolves inside it. Absent, the lookup is the global one.
		private readonly ?RegisterMapperInterface $registerMapper = null,
	) {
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
	 * The view's object queries, over the lazily resolved object service.
	 *
	 * @return ViewObjectQueries
	 */
	private function queries(): ViewObjectQueries {
		return new ViewObjectQueries(objects: $this->objects());
	}//end queries()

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
	public function getKanbanBoard(View $view, array $requestParams = []): array {
		$board = new ViewKanbanBoard(
			objects: $this->objects(),
			schemas: new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper),
			propertyRbac: $this->propertyRbac,
			logger: $this->logger
		);

		return $board->forView(view: $view, requestParams: $requestParams);
	}//end getKanbanBoard()

	/**
	 * Return objects for a calendar view whose `dateField` falls within the
	 * visible range, spanning to `endDateField` when configured
	 * (REQ-VIEW-CAL-04).
	 *
	 * @param View          $view  The calendar view
	 * @param CalendarRange $range The visible range, both ends inclusive
	 *
	 * @return array{viewType: string, dateField: string, endDateField: string|null,
	 *     rangeStart: string, rangeEnd: string, objects: array<int, mixed>, total: int}
	 *
	 * @throws InvalidArgumentException If the view is not a calendar view or its config is incomplete
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
	 */
	public function getCalendarObjects(View $view, CalendarRange $range): array {
		return $this->queries()->calendarObjects(view: $view, range: $range);
	}//end getCalendarObjects()

}//end class
