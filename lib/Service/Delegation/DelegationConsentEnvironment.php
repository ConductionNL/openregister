<?php

/**
 * What the consent service reads besides the grants: the clock and the service accounts.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Delegation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Delegation;

use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The consent service's clock and service-account membership, bundled.
 *
 * @spec openspec/changes/standing-service-account-grants/specs/delegation-grants/spec.md
 */
final class DelegationConsentEnvironment {
	/**
	 * Bundle the clock and the service accounts.
	 *
	 * @param ITimeFactory         $clock           The moment of asking, answering and withdrawing.
	 * @param ServiceAccounts|null $serviceAccounts Which accounts may carry a standing grant; null means none.
	 */
	public function __construct(
		public readonly ITimeFactory $clock,
		public readonly ?ServiceAccounts $serviceAccounts = null,
	) {
	}//end __construct()
}//end class
