<?php

/**
 * OpenRegister AppHost — settings plane contract
 *
 * What a leaf app's controllers ask of its app-scoped settings service, so
 * they type against this contract instead of AppHostSettingsService itself.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-settings-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

/**
 * An app-scoped settings service: its settings, its feature toggles and its register import.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @spec openspec/specs/apphost-settings-plane/spec.md
 */
interface AppHostSettingsServiceInterface {
	/**
	 * Whether OpenRegister is installed and enabled.
	 *
	 * @return bool
	 */
	public function isOpenRegisterAvailable(): bool;

	/**
	 * Retrieve all current settings.
	 *
	 * Returns the configured keys plus `openregisters` (availability) and
	 * `isAdmin`. The controller strips admin-sensitive keys for non-admins;
	 * this method does not — it is the controller's gating responsibility.
	 *
	 * @return array<string, mixed>
	 */
	public function getSettings(): array;

	/**
	 * Update the managed settings with the provided data.
	 *
	 * Only keys in the app's configuration keys are written; unknown keys are ignored.
	 *
	 * @param array<string, mixed> $data Submitted data.
	 *
	 * @return array<string, mixed> Refreshed settings.
	 */
	public function updateSettings(array $data): array;

	/**
	 * The effective feature toggles: declared defaults under instance overrides.
	 *
	 * @return array<string, bool> The toggles.
	 */
	public function getFeatures(): array;

	/**
	 * The toggles and how to show them: the merged map and the declarations
	 * (`key`, `label`, `description`, `default`) the admin page draws its
	 * Features section from. Empty for an app that declares none.
	 *
	 * @return array{features: array<string, bool>, featureDeclarations: array<int, mixed>}
	 */
	public function featureSettings(): array;

	/**
	 * Set instance overrides for declared toggles.
	 *
	 * @param array<string, mixed> $overrides The submitted overrides.
	 *
	 * @return array<string, bool> The toggles after the write.
	 *
	 * @throws \OCA\OpenRegister\AppHost\Exception\FeatureToggleRefusedException When a key is not declared.
	 */
	public function updateFeatures(array $overrides): array;

	/**
	 * Whether one declared feature is on.
	 *
	 * 🔴 AN ABSENT TOGGLE SERVICE READS FALSE, not true. This service is the
	 * base every fleet app extends and the toggle service is resolved from the
	 * container, so "I cannot tell" is a real answer here — and the safe
	 * reading of it is that the feature is off. Returning true would mean a
	 * container problem silently switches every guarded feature on.
	 *
	 * @param string $key The toggle.
	 *
	 * @return bool True when the feature is on.
	 */
	public function isFeatureEnabled(string $key): bool;

	/**
	 * Import the app's register JSON via OpenRegister's ConfigurationService.
	 *
	 * Repair-step-safe: when OR is unavailable this returns a failure result
	 * rather than throwing, so a disabled OR degrades instead of fataling.
	 *
	 * @param bool $force Force re-import even when already configured.
	 *
	 * @return array<string, mixed> Result with `success`, `message`, and `version`.
	 *
	 *
	 */
	public function loadConfiguration(bool $force = false): array;
}//end interface
