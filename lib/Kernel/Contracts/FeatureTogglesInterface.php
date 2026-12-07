<?php

/**
 * FeatureTogglesInterface: an app's feature toggles, declared defaults under instance overrides.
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
 *
 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Reads an app's merged feature toggles.
 *
 * The manifest endpoint (Configuration) hands the map to the client; the
 * settings plane (AppHost) owns the toggles and binds its service here (ADR-013).
 *
 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
 */
interface FeatureTogglesInterface {

	/**
	 * The toggles of an app: each declared key, its default under the instance override.
	 *
	 * @param string                  $app          The app id.
	 * @param array<int, mixed>       $declarations The app's `features` declarations (`key`, `default`, optional `failMode`).
	 *
	 * @return array<string, bool> The toggles by key.
	 *
	 * @spec openspec/changes/archive/2026-12-06-feature-toggle-surface/specs/apphost-settings-plane/spec.md
	 */
	public function merged(string $app, array $declarations): array;
}//end interface
