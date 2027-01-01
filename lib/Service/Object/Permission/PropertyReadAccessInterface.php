<?php

/**
 * PropertyReadAccessInterface: one role of PropertyRbacHandlerInterface.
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
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;

/**
 * Whether a property may be read: one property for one request, any property of a schema, the readable part of an object, and value summaries.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface}, which extends it.
 */
interface PropertyReadAccessInterface {

	/**
	 * Whether the current user can read a property of this object.
	 *
	 * @param SchemaProperty        $property The schema and the property name to check
	 * @param PropertyAccessRequest $request  The object data (for conditional matching)
	 *
	 * @return bool True if user can read the property
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (property-level read authorization:
	 *       evaluates the property's read rules against the current user's groups + object conditions)
	 */
	public function canReadProperty(SchemaProperty $property, PropertyAccessRequest $request): bool;

	/**
	 * Whether the current user could read a property on some row.
	 *
	 * @param Schema $schema   Schema containing property definition
	 * @param string $property Property name to check
	 *
	 * @return bool True unless no row could ever show this property to the user
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function couldReadProperty(Schema $schema, string $property): bool;

	/**
	 * The object with only the properties the current user may read.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array  $object Object data to filter
	 *
	 * @return array Filtered object
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#fls-must-strip-restricted-fields-from-api-responses-and-export-outputs (strips unreadable
	 *       property-authorized fields from outgoing data; admin + no-property-auth short-circuit)
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *       (writeOnly stripping runs before the admin bypass — admin is NOT exempt from writeOnly)
	 */
	public function filterReadableProperties(Schema $schema, array $object): array;

	/**
	 * Whether a summary over this property's values (a grouping, a count per value) may be shown to the caller.
	 *
	 * Refused for a property shown only on an explicit reveal outside a trusted context, and for a governed
	 * property the caller's read rule does not admit; fails closed.
	 *
	 * @param Schema|null $schema   The schema the property belongs to; null for a metadata field.
	 * @param string      $property The property name.
	 *
	 * @return bool Whether the summary may be shown.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function maySummariseValues(?Schema $schema, string $property): bool;

	/**
	 * Whether a property may be described to the caller at all (a field in a generated type, a schema description).
	 *
	 * @param Schema|null $schema   The schema the property belongs to; null for a metadata field.
	 * @param string      $property The property name.
	 *
	 * @return bool Whether it may be described.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function maySummarise(?Schema $schema, string $property): bool;

	/**
	 * Whether the caller may read this property on at least one row of the schema.
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return bool Whether some row shows it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function mayReadOnSomeRow(Schema $schema, string $property): bool;
}//end interface
