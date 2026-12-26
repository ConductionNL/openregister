<?php

/**
 * Integration access and status: what a provider asks of its users and how it is doing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * The permission an integration requires, its credential requirements and its
 * health and auth status, as the admin UI and the OCS capabilities show them.
 * One role of {@see IntegrationProvider}, which extends it: every provider
 * implements it, and a caller that only reads these descriptors types against it.
 */
interface IntegrationAccessStatus {
	/**
	 * Optional permission required to use this integration.
	 *
	 * Returning null (default) means access inherits from the
	 * underlying object's RBAC + the NC app's own permissions. When
	 * a string is returned the registry calls AuthorizationService
	 * with the current user and target object to gate visibility
	 * (AD-16).
	 *
	 * @return string|null Permission string or null.
	 *
	 * @spec exclude Interface method declaration — pure contract shape; the behaviour lives in the implementing
	 *              providers (annotated to their integration-* change / pluggable-integration-registry task-1).
	 */
	public function requiresPermission(): ?string;

	/**
	 * Credential requirements for the integration.
	 *
	 * Shape: `['type' => 'none'|'oauth2'|'api-key'|'basic', 'configSchema' => [...]]`.
	 * Built-in NC integrations return `['type' => 'none']`. External
	 * providers describe the auth shape so OpenRegister's admin UI
	 * can render configure-buttons that delegate to OpenConnector's
	 * credential management (AD-15).
	 *
	 * @return array<string,mixed> Auth-requirements descriptor.
	 *
	 * @spec exclude Interface method declaration — pure contract shape; the behaviour lives in the implementing
	 *              providers (annotated to their integration-* change / pluggable-integration-registry task-1).
	 */
	public function authRequirements(): array;

	/**
	 * Health + auth status for display in admin UI and OCS capabilities.
	 *
	 * Shape: `['status' => 'ok'|'degraded'|'unavailable', 'authStatus' => 'configured'|'missing'|'expired', 'message' => ?string]`.
	 *
	 * SHOULD be cheap to call — implementations are expected to use
	 * a per-request cache. Per AD-23 health is NOT called on every
	 * render; it's used by admin UI and the OCS capabilities response
	 * for discovery (AD-17).
	 *
	 * @return array<string,mixed> Health + auth descriptor.
	 *
	 * @spec exclude Interface method declaration — pure contract shape; the behaviour lives in the implementing
	 *              providers (annotated to their integration-* change / pluggable-integration-registry task-1).
	 */
	public function health(): array;
}//end interface
