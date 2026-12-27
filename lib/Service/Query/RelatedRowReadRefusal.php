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
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Support\OrderParameter;

/**
 * The property read rule, asked of a query's own filters and sort fields.
 *
 * Which rows match, and in which order, would answer what the property read
 * rule withholds, so a filter or sort on such a property ends the query.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
 */
final class RelatedRowReadRefusal {

	/**
	 * The access rules.
	 *
	 * @param RelatedRowAccess $access The property read rule and the value-filter admission.
	 */
	public function __construct(
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

	/**
	 * Whether the caller may read a property.
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return bool False when it is withheld.
	 */
	public function mayReadProperty(Schema $schema, string $property): bool {
		return $this->access->mayReadProperty(schema: $schema, property: $property);
	}//end mayReadProperty()

	/**
	 * Refuse a top-level filter or sort on a property the caller may not read.
	 *
	 * A query with RBAC off, or a system operation, is not asked. An exact filter
	 * on a value the rule would show the caller on every matching row is
	 * admitted; a sort never is.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema       $schema The schema being searched.
	 *
	 * @return void
	 *
	 * @throws ExplicitRevealQueryException When the query filters or sorts on such a property.
	 */
	public function refuseUnreadableFilterOrSort(array $query, Schema $schema): void {
		if ($this->readRulesApply(query: $query, schema: $schema) === false) {
			return;
		}

		$order = (new OrderParameter(order: ($query['_order'] ?? [])))->fields();
		foreach (self::filteredOrSorted(query: $query, order: $order, schema: $schema) as $name) {
			if ($this->withholds(schema: $schema, property: $name, query: $query) === true) {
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
		return in_array(($query['_rbac'] ?? true), [false, 'false', '0', 0], true) === false
			&& (new SystemOperationContext())->isActive() === false
			&& (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === true;
	}//end readRulesApply()

	/**
	 * Whether a filter or sort on a property would reveal what its read rule withholds from the caller.
	 *
	 * @param Schema       $schema   The schema being searched.
	 * @param string       $property The property the query names.
	 * @param array<mixed> $query    The search query, whose `_order` names the sort fields.
	 *
	 * @return bool True when the query must be refused.
	 */
	private function withholds(Schema $schema, string $property, array $query): bool {
		if ($this->mayReadProperty(schema: $schema, property: $property) === true) {
			return false;
		}

		$order = (new OrderParameter(order: ($query['_order'] ?? [])))->fields();

		return array_key_exists($property, $order) === true
			|| $this->access->mayFilterOnValue(schema: $schema, property: $property, query: $query) === false;
	}//end withholds()
}//end class
