<?php

/**
 * ViewObjectQueries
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Support\FilterParams;
use OCP\AppFramework\Db\Entity;

/**
 * The objects of a calendar view in a date range: those that start in the
 * range and, with an end-date field, those that span it, each object once.
 * Also builds the object query a view's stored query narrows to, which the
 * kanban board uses too. ViewPresentationService delegates to it.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewObjectQueries {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object search, scoped to the view's register and schema here.
	 */
	public function __construct(private readonly ObjectOperationsInterface $objects) {
	}//end __construct()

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
	public function calendarObjects(View $view, CalendarRange $range): array {
		$calendar = $this->calendarSpec(view: $view);
		$baseQuery = $this->calendarBaseQuery(query: ($view->getQuery() ?? []));
		$calendar += ['rangeStart' => $range->start, 'rangeEnd' => $range->end];

		$objectsById = $this->mergeByIdentity(queries: $this->calendarQueries(baseQuery: $baseQuery, calendar: $calendar));

		return ['viewType' => 'calendar'] + $calendar + ['objects' => array_values($objectsById), 'total' => count($objectsById)];
	}//end calendarObjects()

	/**
	 * Read a calendar view's date fields, refusing a view that is not a usable calendar.
	 *
	 * An `endDateField` that is not a non-empty string reads as none.
	 *
	 * @param View $view The view.
	 *
	 * @return array{dateField: string, endDateField: string|null}
	 *
	 * @throws InvalidArgumentException If the view is not a calendar view or has no dateField.
	 */
	private function calendarSpec(View $view): array {
		$presentation = $view->getPresentation();
		$viewType = $presentation['viewType'] ?? 'table';
		if ($viewType !== 'calendar') {
			throw new InvalidArgumentException('View is not a calendar view (viewType is "' . $viewType . '")');
		}

		$calendarConfig = $presentation['calendar'] ?? [];
		$dateField = $calendarConfig['dateField'] ?? null;
		if (is_string($dateField) === false || $dateField === '') {
			throw new InvalidArgumentException('Calendar view is missing calendar.dateField');
		}

		return ['dateField' => $dateField, 'endDateField' => $this->nonEmptyStringOrNull(value: ($calendarConfig['endDateField'] ?? null))];
	}//end calendarSpec()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function nonEmptyStringOrNull(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyStringOrNull()

	/**
	 * Scope the object service to the calendar view's register and schema, and build its base query.
	 *
	 * @param array<string, mixed> $query The view's stored query.
	 *
	 * @return array<string, mixed> The base object query.
	 *
	 * @throws InvalidArgumentException If the query names no register or no schema.
	 */
	private function calendarBaseQuery(array $query): array {
		$registerRef = $query['registers'][0] ?? null;
		$schemaRef = $query['schemas'][0] ?? null;
		if ($registerRef === null || $schemaRef === null) {
			throw new InvalidArgumentException('Calendar view requires a register and schema in its query');
		}

		$this->objects->setRegister(register: $registerRef);
		$this->objects->setSchema(schema: $schemaRef);

		return $this->baseObjectQuery(query: $query);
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
			foreach (($this->objects->searchObjectsPaginated(query: $query)['results'] ?? []) as $object) {
				$objectsById[$this->objectIdentity(object: $object)] = $object;
			}
		}

		return $objectsById;
	}//end mergeByIdentity()

	/**
	 * Build the base object-query filters/sort from a view's stored query,
	 * preserved unchanged (REQ-VIEW-KANBAN-02: "filters and sort preserved").
	 *
	 * @param array<string, mixed> $query The view's stored query
	 *
	 * @return array<string, mixed> The base object-query filters/sort
	 */
	public function baseObjectQuery(array $query): array {
		$objectQuery = [];

		if (empty($query['filters']) === false && is_array($query['filters']) === true) {
			$objectQuery = array_merge($objectQuery, FilterParams::withoutResolvedReaderKeys(query: $query['filters']));
		}

		if (empty($query['sort']) === false) {
			$objectQuery['_order'] = $query['sort'];
		}

		return $objectQuery;
	}//end baseObjectQuery()

	/**
	 * Derive a stable identity for an object result used to de-duplicate
	 * the starting/spanning calendar query merge.
	 *
	 * @param mixed $object A single result row from searchObjectsPaginated()
	 *
	 * @return string The object's identity key
	 */
	private function objectIdentity(mixed $object): string {
		if (is_array($object) === true) {
			return $this->rowIdentity(row: $object);
		}

		// Nextcloud entities serve get*() through Entity::__call() and declare the
		// accessors only as `@method`, so method_exists($row, 'getId') is FALSE for
		// every ObjectEntity searchObjectsPaginated() hands back. That sent both
		// queries to spl_object_hash(), which is unique per PHP instance — so the
		// same DB row, hydrated once by the "starting" query and once by the
		// "spanning" query, produced TWO keys and rendered twice on the calendar.
		$identity = null;
		if ($object instanceof Entity) {
			$identity = $this->entityIdentity(entity: $object);
		}

		return $identity ?? spl_object_hash((object)$object);
	}//end objectIdentity()

	/**
	 * Identity of an array row: its id, else its uuid, else a hash of the row.
	 *
	 * @param array<mixed> $row The row.
	 *
	 * @return string
	 */
	private function rowIdentity(array $row): string {
		$id = $row['id'] ?? $row['uuid'] ?? null;
		if ($id !== null) {
			return (string) $id;
		}

		return hash(algo: 'xxh128', data: serialize($row));
	}//end rowIdentity()

	/**
	 * Identity of an entity: its uuid, else its id, else none.
	 *
	 * The uuid is read only when property_exists() says the entity has one: the
	 * membership test Entity::getter() itself uses.
	 * uuid is preferred over id so an entity row and an already-rendered array
	 * row of the SAME object collapse to one key: getObject()/jsonSerialize()
	 * publish the uuid under 'id', which is what rowIdentity() reads.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return string|null
	 */
	private function entityIdentity(Entity $entity): ?string {
		$uuid = self::declaredUuid(entity: $entity);
		if ($uuid !== null) {
			return $uuid;
		}

		if ($entity->getId() !== null) {
			return (string) $entity->getId();
		}

		return null;
	}//end entityIdentity()

	/**
	 * The entity's uuid when it declares one and it is not empty, else null.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return string|null
	 */
	private static function declaredUuid(Entity $entity): ?string {
		if (property_exists($entity, 'uuid') === false) {
			return null;
		}

		// A plain Entity declares getUuid() only through __call(); the callable dispatches as a direct call would.
		$uuid = call_user_func([$entity, 'getUuid']);
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return (string) $uuid;
	}//end declaredUuid()
}//end class
