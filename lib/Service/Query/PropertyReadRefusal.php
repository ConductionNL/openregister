<?php

/**
 * Refuses a filter or sort on a property the caller may not read.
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
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Db\MagicMapper\OrderParameter;

/**
 * Refuses a top-level filter or sort on a property the caller may not read.
 *
 * Which rows match, and in which order, would answer what the property read
 * rule withholds. A query with RBAC off, or a system operation, is not asked.
 * An exact filter on a value the rule would show the caller on every matching
 * row (a player's own uid on `ownerUid`) is admitted; a sort never is.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
 */
class PropertyReadRefusal {

	/**
	 * The access rules.
	 *
	 * @param RelatedRowAccess $access The property read rule and the filter-value admission.
	 */
	public function __construct(
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

	/**
	 * Refuse the query when it filters or sorts on a property the caller may not read.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return void
	 *
	 * @throws ExplicitRevealQueryException When the query filters or sorts on such a property.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function refuse(array $query, Schema $schema): void {
		if ($this->readRulesApply(query: $query, schema: $schema) === false) {
			return;
		}

		$order  = (new OrderParameter(order: ($query['_order'] ?? [])))->fields();
		$search = ['query' => $query, 'order' => $order, 'schema' => $schema];
		foreach (self::filteredOrSorted(search: $search) as $name) {
			if ($this->withholds(property: $name, search: $search) === true) {
				throw new ExplicitRevealQueryException(
					message: sprintf('\'%s\' cannot be filtered or sorted on.', $name)
				);
			}
		}
	}//end refuse()

	/**
	 * The schema's properties a query filters or sorts on, in the schema's order.
	 *
	 * @param array{query: array<mixed>, order: array<mixed>, schema: Schema} $search The search query, its sort fields and the schema being searched.
	 *
	 * @return list<string>
	 */
	private static function filteredOrSorted(array $search): array {
		$names = [];
		foreach (array_keys($search['schema']->getProperties()) as $name) {
			$name = (string)$name;
			if (array_key_exists($name, $search['query']) === true || array_key_exists($name, $search['order']) === true) {
				$names[] = $name;
			}
		}

		return $names;
	}//end filteredOrSorted()

	/**
	 * Whether property read rules are checked for this query at all.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return bool False with RBAC off, in a system operation, or when no property has a read rule.
	 */
	private function readRulesApply(array $query, Schema $schema): bool {
		return self::rbacOff(value: ($query['_rbac'] ?? true)) === false
			&& (new SystemOperationContext())->isActive() === false
			&& (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === true;
	}//end readRulesApply()

	/**
	 * Whether filtering or sorting on the property would reveal what the read rule withholds.
	 *
	 * @param string                                                          $property The property.
	 * @param array{query: array<mixed>, order: array<mixed>, schema: Schema} $search   The search query, its sort fields and the schema being searched.
	 *
	 * @return bool
	 */
	private function withholds(string $property, array $search): bool {
		['query' => $query, 'order' => $order, 'schema' => $schema] = $search;
		if ($this->access->mayReadProperty(schema: $schema, property: $property) === true) {
			return false;
		}

		return array_key_exists($property, $order) === true
			|| $this->access->mayFilterOnValue(schema: $schema, property: $property, query: $query) === false;
	}//end withholds()

	/**
	 * Whether a `_rbac` value turns RBAC off.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function rbacOff(mixed $value): bool {
		return in_array($value, [false, 'false', '0', 0], true);
	}//end rbacOff()
}//end class
