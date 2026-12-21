<?php

/**
 * OpenRegister AppHost — Feature toggles of one leaf app
 *
 * The toggle-service half of {@see AppHostSettingsService}: resolves the
 * FeatureToggleService lazily from the container and answers the leaf app's
 * merged toggles, updates and single-toggle checks. The declarations stay
 * with the settings service (its overridable hook) and arrive here as a
 * closure, so they are only read when the toggle service resolves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use Closure;

/**
 * Feature toggles of one AppHost leaf app.
 *
 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
 */
class AppHostFeatureToggles {

	/**
	 * Constructor.
	 *
	 * @param string                  $appId    The calling (leaf) app id.
	 * @param AppHostSettingsServices $services Container (toggle service) and logger.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly AppHostSettingsServices $services,
	) {
	}//end __construct()

	/**
	 * Every declared toggle with its effective value; empty when the toggle service is unavailable.
	 *
	 * @param Closure(): array<int, mixed> $declarations Reads the app's declared toggles.
	 *
	 * @return array<string, bool> The toggles.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function merged(Closure $declarations): array {
		$toggles = $this->toggleService();
		if ($toggles === null) {
			return [];
		}

		return $toggles->merged(app: $this->appId, declarations: $declarations());
	}//end merged()

	/**
	 * Store overrides for declared toggles; empty when the toggle service is unavailable.
	 *
	 * @param Closure(): array<int, mixed> $declarations Reads the app's declared toggles.
	 * @param array<string, mixed>         $overrides    The overrides to store.
	 *
	 * @return array<string, bool> The toggles after the update.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function update(Closure $declarations, array $overrides): array {
		$toggles = $this->toggleService();
		if ($toggles === null) {
			return [];
		}

		return $toggles->update(app: $this->appId, declarations: $declarations(), overrides: $overrides);
	}//end update()

	/**
	 * Whether one toggle is on; off when the toggle service is unavailable.
	 *
	 * @param Closure(): array<int, mixed> $declarations Reads the app's declared toggles.
	 * @param string                       $key          The toggle key.
	 *
	 * @return bool Whether it is on.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function isEnabled(Closure $declarations, string $key): bool {
		$toggles = $this->toggleService();
		if ($toggles === null) {
			return false;
		}

		return $toggles->isEnabled(app: $this->appId, key: $key, declarations: $declarations());
	}//end isEnabled()

	/**
	 * The `features` block of the register configuration, as a list; none when it is unreadable.
	 *
	 * @param Closure(): array<int, mixed> $configuration Resolves `[data, version, complete]`.
	 *
	 * @return array<int, mixed> The declared toggles.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function declared(Closure $configuration): array {
		$declarations = [];
		try {
			[$data]   = $configuration();
			$declared = ($data[FeatureToggleService::DECLARATION_KEY] ?? null);
			if (is_array($declared) === true) {
				$declarations = array_values($declared);
			}
		} catch (\Throwable $e) {
			$this->services->logger->warning(
				sprintf('[AppHost:%s] feature declarations unreadable, no toggles offered: %s', $this->appId, $e->getMessage())
			);
		}

		return $declarations;
	}//end declared()

	/**
	 * The toggle service, or null when it cannot be resolved.
	 *
	 * @return FeatureToggleService|null The service.
	 */
	private function toggleService(): ?FeatureToggleService {
		try {
			$service = $this->services->container->get(FeatureToggleService::class);
		} catch (\Throwable $e) {
			$this->services->logger->warning(
				sprintf('[AppHost:%s] feature toggle service unavailable; every toggle reads off: %s', $this->appId, $e->getMessage())
			);
			return null;
		}

		if (($service instanceof FeatureToggleService) === false) {
			return null;
		}

		return $service;
	}//end toggleService()
}//end class
