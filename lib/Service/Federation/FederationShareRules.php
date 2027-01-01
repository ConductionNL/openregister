<?php

/**
 * What decides whether a federated share is still served: its creator's rights and its lifetime.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareCreatorCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface;

/**
 * The creator check and the lifetime of a share, bundled for FederationShareService.
 */
final class FederationShareRules {

	/**
	 * Constructor.
	 *
	 * @param FederationShareCreatorCheckInterface $creatorCheck Judges a share as its creator when it is used.
	 * @param FederationShareLifetimeInterface     $lifetime     How long a share is served.
	 */
	public function __construct(
		public readonly FederationShareCreatorCheckInterface $creatorCheck,
		public readonly FederationShareLifetimeInterface $lifetime,
	) {
	}//end __construct()
}//end class
