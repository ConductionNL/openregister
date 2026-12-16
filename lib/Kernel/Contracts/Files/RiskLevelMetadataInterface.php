<?php

/**
 * RiskLevelMetadataInterface: registers the file risk-level metadata key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Files;

/**
 * Makes sure the openregister-risk-level key exists in Nextcloud's files metadata.
 *
 * Files answers (RiskLevelService); the install/upgrade repair step asks.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/files.md
 */
interface RiskLevelMetadataInterface {

	/**
	 * Register the risk-level metadata key, if it is not registered yet.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-risk-classification/spec.md
	 */
	public function initMetadataKey(): void;
}//end interface
