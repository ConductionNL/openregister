<?php

/**
 * OpenRegister ViewPresentationParts (identity, base query, config and grouping of a view's presentation)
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
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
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
class ViewPresentationParts {

	/**
	 * The register mapper, when the parts read a board's register.
	 *
	 * @var RegisterMapperInterface|null
	 */
	private ?RegisterMapperInterface $registerMapper = null;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemaMapper Schema mapper for the grouped property.
	 * @param PropertyAccessInterface $propertyRbac Judges whether the caller may group on a governed property.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly PropertyAccessInterface $propertyRbac,
	) {
	}//end __construct()

	/**
	 * The same parts, reading the board's register so a register-scoped schema slug resolves inside it.
	 *
	 * @param RegisterMapperInterface|null $registerMapper The register mapper; null looks a slug up globally.
	 *
	 * @return static
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function inRegisters(?RegisterMapperInterface $registerMapper): static {
		$parts                 = clone $this;
		$parts->registerMapper = $registerMapper;

		return $parts;
	}//end inRegisters()


	/**
	 * Derive a stable identity for an object result used to de-duplicate
	 * the starting/spanning calendar query merge.
	 *
	 * @param mixed $object A single result row from searchObjectsPaginated()
	 *
	 * @return string The object's identity key
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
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
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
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
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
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

	/**
	 * Read a kanban view's config, refusing a view that is not a usable kanban board.
	 *
	 * @param View $view The view.
	 *
	 * @return array<string, mixed> The kanban config, with a non-empty string groupByField.
	 *
	 * @throws InvalidArgumentException If the view is not a kanban view or has no groupByField.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function config(View $view): array {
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
	}//end config()


	/**
	 * The register and schema references a view's query names.
	 *
	 * @param array<string, mixed> $query The view's stored query.
	 * @param string               $kind  The view kind, for the refusal message.
	 *
	 * @return array{0: mixed, 1: mixed} The register and schema references.
	 *
	 * @throws InvalidArgumentException If the query names no register or no schema.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function scopeOf(array $query, string $kind): array {
		$registerRef = $query['registers'][0] ?? null;
		$schemaRef = $query['schemas'][0] ?? null;
		if ($registerRef === null || $schemaRef === null) {
			throw new InvalidArgumentException($kind . ' view requires a register and schema in its query');
		}

		return [$registerRef, $schemaRef];
	}//end scopeOf()

	/**
	 * The grouped property's `enum`, if any, once the caller is allowed to group on it.
	 *
	 * @param array{0: mixed, 1: mixed} $scope        The board's register and schema references (see scopeOf()).
	 * @param string                    $groupByField The grouping property.
	 *
	 * @return mixed The grouped property's `enum`, if any.
	 *
	 * @throws InvalidArgumentException If the caller may not see the property's values.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
	 */
	public function enumOf(array $scope, string $groupByField): mixed {
		[$registerRef, $schemaRef] = $scope;
		// The board's own register first: the same register setSchema() resolves
		// the slug in, so the grouping and the cards name one schema.
		$refs   = new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper);
		$schema = $refs->find(schemaRef: $schemaRef, register: $registerRef);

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

		return $schema->getProperties()[$groupByField]['enum'] ?? null;
	}//end enumOf()

}//end class
