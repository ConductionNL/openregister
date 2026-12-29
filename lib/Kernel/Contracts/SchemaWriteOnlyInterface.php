<?php
/**
 * SchemaWriteOnlyInterface: the write-only property and path rules of a Schema.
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
 * The write-only property and path rules of a Schema; split out of SchemaPropertyAuthorizationInterface so callers that
 * redact responses depend on 4 methods.
 */
interface SchemaWriteOnlyInterface {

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
}
