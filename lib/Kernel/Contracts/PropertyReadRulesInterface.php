<?php
/**
 * PropertyReadRulesInterface: the property-level read rules, for readers outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Which properties of a schema the current user may read.
 *
 * Implemented by \OCA\OpenRegister\Service\Rbac\PropertyReadRules (Core) over the property RBAC
 * handler; other components type against this contract (ADR-013 Rule 1).
 */
interface PropertyReadRulesInterface {

	/**
	 * Whether the current user could read a property on some row.
	 *
	 * @param SchemaInterface $schema   Schema containing the property definition.
	 * @param string          $property Property name to check.
	 *
	 * @return bool True unless no row could ever show this property to the user.
	 */
	public function couldReadProperty(SchemaInterface $schema, string $property): bool;

	/**
	 * The object with only the properties the current user may read.
	 *
	 * @param SchemaInterface      $schema Schema containing the property definitions.
	 * @param array<string, mixed> $object Object data to filter.
	 *
	 * @return array<string, mixed> The filtered object.
	 */
	public function filterReadableProperties(SchemaInterface $schema, array $object): array;
}//end interface
