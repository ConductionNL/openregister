<?php
/**
 * PropertyReadRules: the Kernel property read rules over the property RBAC handler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;

/**
 * Hands a Kernel schema to the property RBAC handler; any other schema reads nothing.
 */
final class PropertyReadRules implements PropertyReadRulesInterface {

	/**
	 * Constructor.
	 *
	 * @param PropertyRbacHandlerInterface $propertyRbac The property-level read rules.
	 */
	public function __construct(
		private readonly PropertyRbacHandlerInterface $propertyRbac,
	) {
	}//end __construct()

	/**
	 * Whether the current user could read a property on some row.
	 *
	 * @param SchemaInterface $schema   Schema containing the property definition.
	 * @param string          $property Property name to check.
	 *
	 * @return bool False for a schema that is not a stored schema.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function couldReadProperty(SchemaInterface $schema, string $property): bool {
		if ($schema instanceof Schema === false) {
			return false;
		}

		return $this->propertyRbac->couldReadProperty($schema, $property);
	}//end couldReadProperty()

	/**
	 * The object with only the properties the current user may read.
	 *
	 * @param SchemaInterface      $schema Schema containing the property definitions.
	 * @param array<string, mixed> $object Object data to filter.
	 *
	 * @return array<string, mixed> The filtered object; empty for a schema that is not a stored schema.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function filterReadableProperties(SchemaInterface $schema, array $object): array {
		if ($schema instanceof Schema === false) {
			return [];
		}

		return $this->propertyRbac->filterReadableProperties($schema, $object);
	}//end filterReadableProperties()
}//end class
