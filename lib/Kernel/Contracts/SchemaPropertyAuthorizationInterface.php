<?php
/**
 * SchemaPropertyAuthorizationInterface: the property authorization, write-only and encrypted property rules of a Schema.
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
 * The property authorization, write-only and encrypted property rules of a Schema; split out of SchemaInterface so
 * callers depend on 13 methods, not 59.
 */
interface SchemaPropertyAuthorizationInterface {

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
	 * Check if any property in the schema is declared write-only.
	 *
	 * A property carrying the JSON Schema / OpenAPI keyword `writeOnly: true`
	 * is a write-only secret: it may be written but is NEVER returned on read,
	 * for anyone (including admin). This is used to decide whether the render
	 * path must apply write-only stripping (see PropertyRbacHandler).
	 *
	 * @return bool True if at least one property has writeOnly === true
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	public function hasWriteOnlyProperties(): bool;

	/**
	 * Get the names of all properties declared write-only (`writeOnly: true`).
	 *
	 * @return array<int, string> List of write-only property names
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	public function getWriteOnlyProperties(): array;

	/**
	 * Whether the schema declares any nested write-only dot-paths.
	 *
	 * Companion to hasWriteOnlyProperties(): that one answers "does a declared
	 * property carry `writeOnly: true`", this one answers "does the schema
	 * declare a nested path as write-only". The render path must strip when
	 * EITHER is true, so every gate checks both.
	 *
	 * @return bool True when at least one nested write-only path is declared.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 */
	public function hasWriteOnlyPaths(): bool;

	/**
	 * Get the nested write-only dot-paths declared by this schema.
	 *
	 * Paths are dot-separated and rooted at a declared top-level property,
	 * e.g. `configuration.authentication.client_secret`. A path denotes the
	 * value at that location AND everything beneath it, so declaring
	 * `configuration.authentication` strips the whole sub-tree.
	 *
	 * @return array<int, string> Declared write-only dot-paths (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 */
	public function getWriteOnlyPaths(): array;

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

	/**
	 * Whether a hydrated authorization block waits for the Core check.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function authorizationUnchecked(): bool;

	/**
	 * Record that the Core check accepted the authorization block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function acceptCheckedAuthorization(): void;
}
