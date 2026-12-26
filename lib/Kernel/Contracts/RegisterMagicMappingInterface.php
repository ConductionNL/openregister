<?php
/**
 * RegisterMagicMappingInterface: the per-schema magic mapping switches of a Register.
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

use OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions;

/**
 * Per-schema magic mapping switches of a register; split out of RegisterInterface so
 * callers that only toggle or read magic mapping depend on five methods, not eighteen.
 */
interface RegisterMagicMappingInterface {

	/**
	 * Check if magic mapping is enabled for a specific schema in this register.
	 *
	 * This is the SINGLE SOURCE OF TRUTH for magic mapping checks.
	 * All other classes should delegate to this method.
	 *
	 * Supports two configuration formats:
	 * - New format: { "schemas": { "<slug>": { "magicMapping": true } } }
	 * - Legacy format: { "enableMagicMapping": true, "magicMappingSchemas": ["<slug>", "<id>"] }
	 *
	 * @param int $schemaId The schema ID to check.
	 * @param string|null $schemaSlug Optional schema slug to also check in configuration.
	 *
	 * @return bool True if magic mapping is enabled for this schema.
	 */
	public function isMagicMappingEnabledForSchema(int $schemaId, ?string $schemaSlug = null): bool;

	/**
	 * Check if auto-create table is enabled for a specific schema in this register.
	 *
	 * Supports both configuration formats (new and legacy).
	 * Note: Legacy format doesn't have per-schema autoCreateTable, so defaults to true if magicMapping is enabled.
	 *
	 * @param int $schemaId The schema ID to check.
	 * @param string|null $schemaSlug Optional schema slug to also check in configuration.
	 *
	 * @return bool True if auto-create table is enabled for this schema.
	 */
	public function isAutoCreateTableEnabledForSchema(int $schemaId, ?string $schemaSlug = null): bool;

	/**
	 * Enable magic mapping for a specific schema in this register.
	 *
	 * @param int                 $schemaId The schema ID.
	 * @param MagicMappingOptions $options  Whether to auto-create the table (default: true) and an optional
	 *                                      comment describing why magic mapping is enabled.
	 *
	 * @return static Returns self for method chaining.
	 */
	public function enableMagicMappingForSchema(int $schemaId, MagicMappingOptions $options = new MagicMappingOptions()): static;

	/**
	 * Disable magic mapping for a specific schema in this register.
	 *
	 * @param int $schemaId The schema ID.
	 *
	 * @return static Returns self for method chaining.
	 */
	public function disableMagicMappingForSchema(int $schemaId): static;

	/**
	 * Get all schema IDs that have magic mapping enabled in this register.
	 *
	 * @return int[] Array of schema IDs with magic mapping enabled.
	 *
	 * @psalm-return list<int>
	 */
	public function getSchemasWithMagicMapping(): array;
}//end interface
