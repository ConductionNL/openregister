<?php

/**
 * OrganisationDefaultsInterface: the default organisation: ensuring it, its id and settings, and the organisation a new entity gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Organisation;

/**
 * The default organisation: ensuring it, its id and settings, and the organisation a new entity gets.
 *
 * A role of OrganisationServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface OrganisationDefaultsInterface {

	/**
	 * Ensure default organisation exists, create if needed
	 * Uses static application-level caching for performance optimization
	 *
	 * @return Organisation The default organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function ensureDefaultOrganisation(): Organisation;

	/**
	 * Get Organisation settings only
	 *
	 * @return (mixed|null|true)[][] Organisation configuration
	 *
	 * @throws \RuntimeException If Organisation settings retrieval fails
	 *
	 * @psalm-return array{organisation: array{default_organisation: mixed|null,
	 *               auto_create_default_organisation: mixed|true}}
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getOrganisationSettingsOnly(): array;

	/**
	 * Get default organisation UUID from settings
	 *
	 * @return string|null Default organisation UUID or null if not set
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getDefaultOrganisationUuid(): ?string;

	/**
	 * Clear default organisation cache (public method for external use)
	 *
	 * @return void
	 *
	 * @spec exclude Trivial static default-org cache reset; no business logic.
	 */
	public function clearDefaultOrganisationCache(): void;

	/**
	 * Get the default organisation UUID from config
	 *
	 * @return null|string The UUID of the default organisation, or null if not set
	 *
	 * @spec exclude Trivial app-config getter for the defaultOrganisation key; no business logic.
	 */
	public function getDefaultOrganisationId(): ?string;

	/**
	 * Set the default organisation UUID in config
	 *
	 * @param string $uuid The UUID of the organisation to set as default
	 *
	 * @return void
	 *
	 * @spec exclude Trivial app-config setter + cache bust; no business logic.
	 */
	public function setDefaultOrganisationId(string $uuid): void;

	/**
	 * Get the organisation UUID to use for creating new entities
	 * Uses the active organisation or falls back to default
	 *
	 * @return null|string The organisation UUID to use
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getOrganisationForNewEntity(): ?string;
}//end interface
