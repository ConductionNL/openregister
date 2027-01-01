<?php
/**
 * SchemaConfigurationCheckInterface: what a schema configuration is stored as.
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
 * Checks a schema configuration the way a schema write does, without a schema.
 *
 * For a caller outside Core that needs a configuration as it would be stored
 * (an import comparing a declared configuration with the stored one, a guard
 * reading the actions an unsaved body declares).
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
interface SchemaConfigurationCheckInterface {

	/**
	 * The configuration a schema write would store: the kept keys, null when none is kept.
	 *
	 * @param array<string, mixed>      $configuration The configuration as declared.
	 * @param array<string, mixed>|null $properties    The schema's properties, which a write-only path must be rooted at.
	 *
	 * @throws \Exception When the write would refuse the configuration.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function checked(array $configuration, ?array $properties): ?array;
}//end interface
