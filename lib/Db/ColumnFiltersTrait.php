<?php

/**
 * ColumnFiltersTrait: turn a list read's column filters into conditions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use ReflectionClass;
use ReflectionProperty;

/**
 * One condition per column filter of a list read.
 */
trait ColumnFiltersTrait {

	/**
	 * Add a condition per filter: `IS NOT NULL` and `IS NULL` as a null check,
	 * any other value as equality.
	 *
	 * @param IQueryBuilder $qb      The builder to add the conditions to.
	 * @param array|null    $filters Column name to value.
	 *
	 * @return void
	 *
	 * @spec exclude shared mapper plumbing, not a capability of its own
	 */
	private function applyColumnFilters(IQueryBuilder $qb, ?array $filters): void {
		foreach ($this->knownColumnFilters(filters: $filters) as $filter => $value) {
			if ($value === 'IS NOT NULL') {
				$qb->andWhere($qb->expr()->isNotNull($filter));
				continue;
			}

			if ($value === 'IS NULL') {
				$qb->andWhere($qb->expr()->isNull($filter));
				continue;
			}

			$qb->andWhere($qb->expr()->eq($filter, $qb->createNamedParameter($value)));
		}
	}//end applyColumnFilters()

	/**
	 * The filters that name a column of this mapper's entity, keyed by column.
	 *
	 * A list read passes its whole query string as filters, so a paging or
	 * unknown parameter (`limit`, `_limit`, `foo`) would otherwise become a
	 * condition on a column that does not exist and answer 500. A filter may
	 * name the column (`created_at`) or the property (`createdAt`).
	 *
	 * @param array|null $filters Filter name to value.
	 *
	 * @return array<string, mixed> Column name to value.
	 *
	 * @spec exclude shared mapper plumbing, not a capability of its own
	 */
	private function knownColumnFilters(?array $filters): array {
		$entityClass = (get_object_vars($this)['entityClass'] ?? null);
		if (is_string($entityClass) === false || is_a($entityClass, Entity::class, true) === false) {
			return $filters ?? [];
		}

		$entity  = new $entityClass();
		$columns = [];
		foreach (self::entityProperties(entityClass: $entityClass) as $property) {
			$columns[$entity->propertyToColumn($property)] = true;
		}

		$known = [];
		foreach ($filters ?? [] as $filter => $value) {
			if (is_string($filter) === false || $filter === '') {
				continue;
			}

			$column = $filter;
			if (isset($columns[$column]) === false) {
				$column = $entity->propertyToColumn($filter);
			}

			if (isset($columns[$column]) === true) {
				$known[$column] = $value;
			}
		}

		return $known;
	}//end knownColumnFilters()

	/**
	 * The stored properties of an entity class: its non-static properties not starting with `_`.
	 *
	 * @param class-string<Entity> $entityClass The entity class.
	 *
	 * @return list<string> Property names.
	 */
	private static function entityProperties(string $entityClass): array {
		static $cache = [];
		if (isset($cache[$entityClass]) === true) {
			return $cache[$entityClass];
		}

		$names = [];
		$class = new ReflectionClass($entityClass);
		foreach ($class->getProperties() as $property) {
			if ($property->isStatic() === true || str_starts_with($property->getName(), '_') === true) {
				continue;
			}

			if (($property->getModifiers() & ReflectionProperty::IS_PRIVATE) !== 0) {
				continue;
			}

			$names[] = $property->getName();
		}

		$cache[$entityClass] = $names;
		return $names;
	}//end entityProperties()
}//end trait
