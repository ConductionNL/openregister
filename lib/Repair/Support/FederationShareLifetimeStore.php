<?php

/**
 * OpenRegister federation share lifetime store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareLifetimeInterface;
use OCP\IDBConnection;

/**
 * The database and how long a federation share is served.
 *
 * @spec exclude Constructor bundle for the GiveFederationSharesALifetime repair step, no behaviour of its own.
 */
final class FederationShareLifetimeStore {
	/**
	 * Bundle the two.
	 *
	 * @param IDBConnection                    $db       The database.
	 * @param FederationShareLifetimeInterface $lifetime How long a share is served.
	 *
	 * @spec exclude Constructor bundle for the GiveFederationSharesALifetime repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly FederationShareLifetimeInterface $lifetime,
	) {
	}//end __construct()
}//end class
