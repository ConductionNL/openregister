<?php

/**
 * StoredSecretSealerInterface: a stored secret sealed at rest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Seals a webhook secret or a consumer's secret configuration values before they are stored.
 *
 * The secret store (Integrations) seals; the repair step that protects secrets
 * stored in clear (Platform) only asks for the sealed value.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
interface StoredSecretSealerInterface {

	/**
	 * The value sealed; null, empty and already sealed values come back as they are.
	 *
	 * @param string|null $value The plain value.
	 *
	 * @return string|null The sealed value.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function seal(string|null $value): string|null;

	/**
	 * A consumer's authorization configuration with its secret values sealed.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function sealConfiguration(array $configuration): array;
}//end interface
