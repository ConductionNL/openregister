<?php

/**
 * OpenRegister AppHost — Store Install Choice
 *
 * The item a caller asked to install and the target it chose.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Store
 * @package  OCA\OpenRegister\AppHost\Store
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

namespace OCA\OpenRegister\AppHost\Store;

/**
 * One install request: which item, and into which declared target ('' for none).
 *
 * @spec openspec/changes/store-installed-in/specs/apphost-store-plane/spec.md#requirement-the-store-reports-where-each-item-is-installed
 */
final class StoreInstallChoice {

	/**
	 * Constructor.
	 *
	 * @param string $slug   The item slug.
	 * @param string $target The chosen install target, '' for none.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $target = '',
	) {
	}//end __construct()
}//end class
