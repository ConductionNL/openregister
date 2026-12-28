<?php

/**
 * OpenRegister AppHost — Store Install Plan
 *
 * The declared store block together with what the caller asked to install.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\AppHost\Controller\Support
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

namespace OCA\OpenRegister\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Store\StoreInstallChoice;
use OCA\OpenRegister\AppHost\Store\StoreManifest;

/**
 * An install the store controller has accepted: the store it goes through and the caller's choice.
 *
 * @spec openspec/changes/store-installed-in/specs/apphost-store-plane/spec.md#requirement-the-store-reports-where-each-item-is-installed
 */
final class StoreInstallPlan {

	/**
	 * Constructor.
	 *
	 * @param StoreManifest      $store  The declared store block.
	 * @param StoreInstallChoice $choice The item and the target the caller chose.
	 */
	public function __construct(
		public readonly StoreManifest $store,
		public readonly StoreInstallChoice $choice,
	) {
	}//end __construct()
}//end class
