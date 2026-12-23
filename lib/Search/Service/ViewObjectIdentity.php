<?php

/**
 * OpenRegister ViewObjectIdentity (identity and base query of a view's object results)
 *
 * The identity key of an object result row, used to collapse the same object
 * returned by two queries of one calendar read.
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
 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Support\FilterParams;
use OCP\AppFramework\Db\Entity;

/**
 * Derives a stable identity for an object result row.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
 */
class ViewObjectIdentity {

	/**
	 * Derive a stable identity for an object result used to de-duplicate
	 * the starting/spanning calendar query merge.
	 *
	 * @param mixed $object A single result row from searchObjectsPaginated()
	 *
	 * @return string The object's identity key
	 */
	public function of(mixed $object): string {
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
	}//end of()

	/**
	 * Build the base object-query filters/sort from a view's stored query,
	 * preserved unchanged (REQ-VIEW-KANBAN-02: "filters and sort preserved").
	 *
	 * @param array<string, mixed> $query The view's stored query
	 *
	 * @return array<string, mixed> The base object-query filters/sort
	 */
	public function baseQuery(array $query): array {
		$objectQuery = [];

		if (empty($query['filters']) === false && is_array($query['filters']) === true) {
			$objectQuery = array_merge($objectQuery, FilterParams::withoutResolvedReaderKeys(query: $query['filters']));
		}

		if (empty($query['sort']) === false) {
			$objectQuery['_order'] = $query['sort'];
		}

		return $objectQuery;
	}//end baseQuery()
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
	public function calendarSpec(View $view): array {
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
		$uuid = null;
		if (property_exists($entity, 'uuid') === true) {
			// A plain Entity declares getUuid() only through __call(); the callable dispatches as a direct call would.
			$uuid = call_user_func([$entity, 'getUuid']);
		}

		if ($uuid !== null && $uuid !== '') {
			return (string) $uuid;
		}

		if ($entity->getId() !== null) {
			return (string) $entity->getId();
		}

		return null;
	}//end entityIdentity()
}//end class
