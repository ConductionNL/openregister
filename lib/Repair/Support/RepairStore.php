<?php

/**
 * OpenRegister repair store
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

use OCP\IAppConfig;
use OCP\IDBConnection;

/**
 * The database a repair step changes and the app config that holds its done flag.
 *
 * @spec exclude Constructor bundle for the EnsureTaskKeyUniqueIndex repair step, no behaviour of its own.
 */
final class RepairStore {
	/**
	 * Bundle the database and the app config.
	 *
	 * @param IDBConnection $db     The database.
	 * @param IAppConfig    $config The app config.
	 *
	 * @spec exclude Constructor bundle for the EnsureTaskKeyUniqueIndex repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly IAppConfig $config,
	) {
	}//end __construct()
}//end class
