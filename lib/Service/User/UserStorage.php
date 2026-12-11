<?php

/**
 * OpenRegister UserStorage
 *
 * Where the user service keeps user values: config and database.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\User
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/profile-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\User;

use OCP\IConfig;
use OCP\IDBConnection;

/**
 * Where the user service keeps user values: config and database.
 *
 * @spec openspec/specs/profile-actions/spec.md
 */
final readonly class UserStorage {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IConfig       $config The configuration service.
	 * @param IDBConnection $db     Database connection for direct queries.
	 */
	public function __construct(
		public IConfig $config,
		public IDBConnection $db,
	) {
	}//end __construct()
}//end class
