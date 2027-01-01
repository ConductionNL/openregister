<?php

/**
 * PropertyWriteAccessInterface: one role of PropertyRbacHandlerInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyWriteCheck;
use OCA\OpenRegister\Service\SchemaProperty;

/**
 * Whether properties may be written: one property for one request, the unauthorised properties of a write, and whether the caller is an admin.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface}, which extends it.
 */
interface PropertyWriteAccessInterface {

	/**
	 * Whether the current user can update a property of this object.
	 *
	 * @param SchemaProperty        $property The schema and the property name to check
	 * @param PropertyAccessRequest $request  The object data (for conditional matching) and whether this is a create
	 *
	 * @return bool True if user can update the property
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (property-level update authorization,
	 *       with create-mode organisation-match skipping per the FLS-on-create requirement)
	 */
	public function canUpdateProperty(SchemaProperty $property, PropertyAccessRequest $request): bool;

	/**
	 * The submitted properties the current user is not allowed to write.
	 *
	 * @param PropertyWriteCheck $write The schema with its property definitions, the existing object data (empty for
	 *                                  creates) with the create flag, and the incoming data from the client.
	 *
	 * @return array Property names the user cannot update
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (validates incoming writes against
	 *       property update rules; skips unchanged values so PATCH may resubmit protected fields)
	 */
	public function getUnauthorizedProperties(PropertyWriteCheck $write): array;

	/**
	 * The properties a write may not change, for a write described by the Core port value.
	 *
	 * @param Schema        $schema The schema the object belongs to.
	 * @param PropertyWrite $write  The stored object, the create flag and the incoming data.
	 *
	 * @return array<int, string> The refused property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	public function unauthorizedWrites(Schema $schema, PropertyWrite $write): array;

	/**
	 * Whether the current user is in the admin group.
	 *
	 * @return bool True if user is in admin group
	 *
	 * @spec exclude Trivial admin-group membership check helper; no business logic.
	 */
	public function isAdmin(): bool;
}//end interface
