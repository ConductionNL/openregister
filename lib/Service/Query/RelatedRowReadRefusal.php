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
 * Refuses a top-level filter or sort on a property the caller may not read.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowReadRefusal {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowAccess $access The property read rule.
	 */
	public function __construct(
		private readonly RelatedRowAccess $access,
	) {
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

		$asked = ['query' => $query, 'order' => (new OrderParameter(order: ($query['_order'] ?? [])))->fields(), 'schema' => $schema];
		foreach (self::filteredOrSorted(asked: $asked) as $name) {
			if ($this->withholds(asked: $asked, property: $name) === true) {
				throw new ExplicitRevealQueryException(
					message: sprintf('\'%s\' cannot be filtered or sorted on.', $name)
				);
			}
		}
	}//end refuseUnreadableFilterOrSort()

	/**
	 * The schema's properties a query filters or sorts on, in the schema's order.
	 *
	 * @param array{query: array<mixed>, order: array<mixed>, schema: Schema} $asked The search query, its sort fields
	 *                                                                             and the schema being searched.
	 *
	 * @return list<string>
	 */
	private static function filteredOrSorted(array $asked): array {
		$names = [];
		foreach (array_keys($asked['schema']->getProperties()) as $name) {
			$name = (string)$name;
			if (array_key_exists($name, $asked['query']) === true || array_key_exists($name, $asked['order']) === true) {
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
			&& (new SystemOperationContext())->isActive() === false
			&& (new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === true;
	}//end readRulesApply()

	/**
	 * Whether a filter or sort on a property would reveal what its read rule withholds from the caller.
	 *
	 * @param array{query: array<mixed>, order: array<mixed>, schema: Schema} $asked    The search query, its sort
	 *                                                                                fields and the schema searched.
	 * @param string                                                     $property The property the query names.
	 *
	 * @return bool True when the query must be refused.
	 */
	private function withholds(array $asked, string $property): bool {
		$schema = $asked['schema'];
		if ($this->mayReadProperty(schema: $schema, property: $property) === true) {
			return false;
		}

		return array_key_exists($property, $asked['order']) === true
			|| $this->access->mayFilterOnValue(schema: $schema, property: $property, query: $asked['query']) === false;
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
}//end class
