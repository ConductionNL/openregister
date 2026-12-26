<?php
/**
 * SchemaPropertyAuthorizationInterface: the property authorization and encrypted property rules of a Schema.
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

/**
 * The property authorization and encrypted property rules of a Schema; the write-only rules come from
 * SchemaWriteOnlyInterface.
 */
interface SchemaPropertyAuthorizationInterface extends SchemaWriteOnlyInterface {

	/**
	 * Check if any property in the schema has authorization rules defined.
	 *
	 * This is used to determine if property-level RBAC filtering needs to be applied
	 * during object rendering or validation.
	 *
	 * @return bool True if at least one property has non-empty authorization
	 *
	 * @deprecated Ask
	 *             {@see \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::hasAny()} with the
	 *             schema's getProperties() instead; every caller in openregister
	 *             does. Kept until no app calls it.
	 */
	public function hasPropertyAuthorization(): bool;

	/**
	 * Get the authorization rules for a specific property.
	 *
	 * @param string $propertyName The name of the property
	 *
	 * @return array|null The authorization rules or null if none defined
	 *
	 * @deprecated Ask
	 *             {@see \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::forProperty()} with the
	 *             schema's getProperties() instead; every caller in openregister
	 *             does. Kept until no app calls it.
	 */
	public function getPropertyAuthorization(string $propertyName): ?array;

	/**
	 * Get all properties that have authorization rules defined.
	 *
	 * @return array<string, array> Map of property names to their authorization rules
	 *
	 * @deprecated Ask
	 *             {@see \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::all()} with the
	 *             schema's getProperties() instead; every caller in openregister
	 *             does. Kept until no app calls it.
	 */
	public function getPropertiesWithAuthorization(): array;

	/**
	 * Check if any property in the schema is declared encrypted at rest.
	 *
	 * A property carrying `x-openregister-encrypted: true` (the OpenRegister
	 * vendor-extension convention, sibling to `x-openregister-relations` etc.)
	 * is encrypted at rest via {@see \OCA\OpenRegister\Service\FieldEncryptionHandler}
	 * on save and decrypted for authorized reads on render. Used to decide
	 * whether the save/render path must apply the encryption/decryption step,
	 * and whether the magic-table column builder must skip the property.
	 *
	 * @return bool True if at least one property has x-openregister-encrypted === true
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-flagged-properties-are-encrypted-on-save
	 */
	public function hasEncryptedProperties(): bool;

	/**
	 * The names of the properties declared personal data (`x-openregister-personal: true`).
	 *
	 * An export asked to leave personal data out drops these columns and keys.
	 *
	 * @return array<int, string> The personal property names, in schema order.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-export-must-support-filtering-and-column-selection
	 */
	public function getPersonalProperties(): array;

	/**
	 * Get the names of all properties declared encrypted (`x-openregister-encrypted: true`).
	 *
	 * @return array<int, string> List of encrypted property names
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-flagged-properties-are-encrypted-on-save
	 */
	public function getEncryptedProperties(): array;

	/**
	 * Get all groups that have permission for a specific action
	 *
	 * @param string $action The CRUD action to check
	 *
	 * @return array Array of group IDs that have permission, or empty array if all groups have permission
	 */
	public function getAuthorizedGroups(string $action): array;
}
