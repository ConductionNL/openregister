<?php

/**
 * OpenRegister AppHost — the feature toggles of one leaf app
 *
 * Reaches the toggle service through the container and reads one app's toggles
 * through it, so the settings service keeps only the declarations hook.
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

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The effective feature toggles of one app: declared defaults under instance overrides.
 *
 * 🔴 AN ABSENT TOGGLE SERVICE READS OFF, never on. The toggle service is resolved from
 * the container, so "I cannot tell" is a real answer, and the safe reading of it is
 * that the feature is off.
 *
 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
 */
class AppHostFeatures {

	/**
	 * Constructor.
	 *
	 * @param string             $appId     The calling (leaf) app id.
	 * @param ContainerInterface $container The container the toggle service is resolved from.
	 * @param LoggerInterface    $logger    PSR logger.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The `features` block of a register configuration, as a list.
	 *
	 * @param array<string, mixed>|null $data The register configuration, null when none was found.
	 *
	 * @return array<int, mixed> The declared toggles; none when the block is absent.
	 */
	public function declaredIn(?array $data): array {
		$declared = ($data[FeatureToggleService::DECLARATION_KEY] ?? null);
		if (is_array($declared) === true) {
			return array_values($declared);
		}

		return [];
	}//end declaredIn()

	/**
	 * The effective toggles: declared defaults under instance overrides.
	 *
	 * @param \Closure          $declarations Reads the declared toggles; called only when the toggle service is there.
	 *
	 * @return array<string, bool> The toggles; none when the toggle service is unavailable.
	 */
	public function merged(\Closure $declarations): array {
		$toggles = $this->toggles();
		if ($toggles === null) {
			return [];
		}

		return $toggles->merged(app: $this->appId, declarations: $declarations());
	}//end merged()

	/**
	 * Set instance overrides for declared toggles.
	 *
	 * @param \Closure             $declarations Reads the declared toggles; called only when the toggle service is there.
	 * @param array<string, mixed> $overrides    The submitted overrides.
	 *
	 * @return array<string, bool> The toggles after the write.
	 *
	 * @throws \OCA\OpenRegister\AppHost\Exception\FeatureToggleRefusedException When a key is not declared.
	 */
	public function update(\Closure $declarations, array $overrides): array {
		$toggles = $this->toggles();
		if ($toggles === null) {
			return [];
		}

		return $toggles->update(app: $this->appId, declarations: $declarations(), overrides: $overrides);
	}//end update()

	/**
	 * Whether one declared feature is on.
	 *
	 * @param string   $key          The toggle.
	 * @param \Closure          $declarations Reads the declared toggles; called only when the toggle service is there.
	 *
	 * @return bool True when the feature is on; false when the toggle service is unavailable.
	 */
	public function isEnabled(string $key, \Closure $declarations): bool {
		$toggles = $this->toggles();
		if ($toggles === null) {
			return false;
		}

		return $toggles->isEnabled(app: $this->appId, key: $key, declarations: $declarations());
	}//end isEnabled()

	/**
	 * The toggle service, or null when it cannot be resolved.
	 *
	 * @return FeatureToggleService|null The service.
	 */
	private function toggles(): ?FeatureToggleService {
		try {
			$service = $this->container->get(FeatureToggleService::class);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('[AppHost:%s] feature toggle service unavailable; every toggle reads off: %s', $this->appId, $e->getMessage())
			);
			return null;
		}

		if (($service instanceof FeatureToggleService) === false) {
			return null;
		}

		return $service;
	}//end toggles()
}//end class
