<?php

/**
 * Answers whether the caller may read a property, for filters that match on it.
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
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A filter on a property is a boolean oracle on its value.
 *
 * Whether a row matches `field = x` tells the caller what the field holds, one
 * guess at a time, whether or not the response ever contains the field. So the
 * property read rule has to hold for a property a filter NAMES, not only for
 * one a response returns. Facets and aggregates already withhold a property the
 * caller cannot read; this is the same question asked for the filters that
 * reach through a reference or into an object property.
 *
 * The question is asked the way the facet path asks it: the property read rule
 * with an EMPTY object, because a filter is not about one record. A rule that
 * depends on the record therefore does not admit the filter, which is the safe
 * direction. It FAILS CLOSED: when the handler cannot be resolved or throws,
 * the property is treated as unreadable.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
 */
class PropertyReadGuard {

	/**
	 * The guard.
	 *
	 * @param ContainerInterface|null $container Resolves the property read rule lazily (it is built after the query layer).
	 * @param LoggerInterface         $logger    The logger.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the caller may read a property of a schema at all.
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return bool False when the property read rule withholds it, or cannot be evaluated.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	public function mayRead(Schema $schema, string $property): bool {
		if ((new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false) {
			// Nothing on this schema is governed at property level.
			return true;
		}

		if ($this->container === null) {
			return $this->refuseWithoutContainer(property: $property);
		}

		return $this->checkedRead(property: new SchemaProperty(schema: $schema, name: $property), container: $this->container);
	}//end mayRead()

	/**
	 * Whether the caller may filter a property on one exact value it would be shown on every matching row.
	 *
	 * A read rule such as `{group: larpers, match: {ownerUid: $userId}}` withholds
	 * the property in general (mayRead() asks with an empty object), yet a filter
	 * `ownerUid = <the caller>` only returns rows on which the rule shows the
	 * caller that very value, so the match answers nothing the rows do not.
	 * Admitted only when every conditional read rule matches on this property
	 * alone: a rule that also looks at another field cannot be decided from the
	 * filter value, and is refused as before.
	 *
	 * @param SchemaProperty $property The property and the schema it belongs to.
	 * @param mixed          $value    The filter value; only a single string or integer can qualify.
	 *
	 * @return bool True when the read rule admits the caller on rows holding exactly this value.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 */
	public function mayFilterOnValue(SchemaProperty $property, mixed $value): bool {
		if (self::isFilterableValue(value: $value) === false || $this->container === null) {
			return false;
		}

		$rules = self::readRules(schema: $property->schema, property: $property->name);
		if (self::matchesOnlyOn(rules: $rules, property: $property->name) === false) {
			return false;
		}

		return $this->readAdmitsValue(property: $property, value: $value);
	}//end mayFilterOnValue()

	/**
	 * Whether the property's read rule admits the caller on a row holding only this value.
	 * A rule that cannot be checked refuses.
	 *
	 * @param SchemaProperty $property The property and the schema it belongs to.
	 * @param mixed          $value    The filter value.
	 *
	 * @return bool True when the read rule admits the caller.
	 */
	private function readAdmitsValue(SchemaProperty $property, mixed $value): bool {
		$container = $this->container;
		if ($container === null) {
			return false;
		}

		try {
			return $container->get(PropertyRbacHandlerInterface::class)->canReadProperty(
				property: $property,
				request: new PropertyAccessRequest(object: [$property->name => $value])
			);
		} catch (Throwable $e) {
			return $this->refuseUncheckable(property: $property->name, error: $e);
		}
	}//end readAdmitsValue()

	/**
	 * Whether a filter value can qualify: a single string or integer.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return bool
	 */
	private static function isFilterableValue(mixed $value): bool {
		return is_string($value) === true || is_int($value) === true;
	}//end isFilterableValue()

	/**
	 * The read rules a schema declares on one property; empty when it declares none.
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return mixed The rules as declared.
	 */
	private static function readRules(Schema $schema, string $property): mixed {
		return ((new PropertyAuthorization())->forProperty(properties: $schema->getProperties(), propertyName: $property)['read'] ?? []);
	}//end readRules()

	/**
	 * Whether a read rule list has a conditional rule, and every conditional rule matches on the property alone.
	 *
	 * A plain group rule is left out: mayRead() already asked it, and it did not admit the caller.
	 *
	 * @param mixed  $rules    The property's read rules.
	 * @param string $property The property name.
	 *
	 * @return bool
	 */
	private static function matchesOnlyOn(mixed $rules, string $property): bool {
		if (is_array($rules) === false) {
			return false;
		}

		$matches = self::conditionalMatches(rules: $rules);
		foreach ($matches as $match) {
			if (is_array($match) === false || array_keys($match) !== [$property]) {
				return false;
			}
		}

		return $matches !== [];
	}//end matchesOnlyOn()

	/**
	 * The non-empty `match` clause of every conditional rule, in rule order.
	 *
	 * @param array<mixed> $rules The property's read rules.
	 *
	 * @return array<int, mixed> The clauses as written.
	 */
	private static function conditionalMatches(array $rules): array {
		$matches = [];
		foreach ($rules as $rule) {
			$match = self::matchOf(rule: $rule);
			if (empty($match) === false) {
				$matches[] = $match;
			}
		}

		return $matches;
	}//end conditionalMatches()

	/**
	 * A rule's `match` clause, or null when the rule is not a map or has none.
	 *
	 * @param mixed $rule The rule as written.
	 *
	 * @return mixed
	 */
	private static function matchOf(mixed $rule): mixed {
		if (is_array($rule) === false) {
			return null;
		}

		return ($rule['match'] ?? null);
	}//end matchOf()

	/**
	 * Refuse a governed property when there is no container to resolve its read rule.
	 *
	 * @param string $property The property name.
	 *
	 * @return bool Always false.
	 */
	private function refuseWithoutContainer(string $property): bool {
		$this->logger->warning(
			message: '[PropertyReadGuard] No container to resolve the property read rule; treating the property as unreadable',
			context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property]
		);
		return false;
	}//end refuseWithoutContainer()

	/**
	 * Ask the property read rule; a rule that cannot be evaluated refuses.
	 *
	 * @param SchemaProperty     $property  The schema and the property name.
	 * @param ContainerInterface $container Resolves the property RBAC handler.
	 *
	 * @return bool Whether the caller may read the property.
	 */
	private function checkedRead(SchemaProperty $property, ContainerInterface $container): bool {
		try {
			$rbac = $container->get(PropertyRbacHandlerInterface::class);

			return $rbac->canReadProperty(property: $property, request: new PropertyAccessRequest(object: []));
		} catch (Throwable $e) {
			return $this->refuseUncheckable(property: $property->name, error: $e);
		}
	}//end checkedRead()

	/**
	 * Refuse a property whose read rule could not be evaluated, saying why.
	 *
	 * @param string    $property The property name.
	 * @param Throwable $error    Why the rule could not be evaluated.
	 *
	 * @return bool Always false.
	 */
	private function refuseUncheckable(string $property, Throwable $error): bool {
		$this->logger->warning(
			message: '[PropertyReadGuard] Could not check the property read rule; treating the property as unreadable',
			context: [
				'file'      => __FILE__,
				'line'      => __LINE__,
				'property'  => $property,
				'exception' => $error->getMessage(),
			]
		);
		return false;
	}//end refuseUncheckable()
}//end class
