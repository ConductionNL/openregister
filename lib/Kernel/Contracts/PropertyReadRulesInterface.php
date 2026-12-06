<?php
/**
 * PropertyReadRulesInterface: the property-level read rules, as readers outside Core need them.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Db\Schema;

/**
 * Which properties of a schema the current user may read.
 *
 * Extended by \OCA\OpenRegister\Service\PropertyRbacHandlerInterface (Core); other components type
 * against this contract (ADR-013 Rule 1).
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
interface PropertyReadRulesInterface {

	/**
	 * Whether the current user could read a property on some row.
	 *
	 * @param Schema $schema   Schema containing property definition.
	 * @param string $property Property name to check.
	 *
	 * @return bool True unless no row could ever show this property to the user.
	 */
	public function couldReadProperty(Schema $schema, string $property): bool;

	/**
	 * The object with only the properties the current user may read.
	 *
	 * @param Schema $schema Schema containing property definitions.
	 * @param array  $object Object data to filter.
	 *
	 * @return array Filtered object.
	 */
	public function filterReadableProperties(Schema $schema, array $object): array;
}//end interface
