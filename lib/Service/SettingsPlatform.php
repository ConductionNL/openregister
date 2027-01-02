<?php

/**
 * OpenRegister Settings platform
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/settings-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * What the settings facade reads and writes through: the app configuration, the database and the logger.
 *
 * @spec openspec/specs/settings-management/spec.md
 */
final readonly class SettingsPlatform {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IConfig         $config Configuration service.
	 * @param LoggerInterface $logger Logger.
	 * @param IDBConnection   $db     Database connection.
	 */
	public function __construct(
		public IConfig $config,
		public LoggerInterface $logger,
		public IDBConnection $db,
	) {
	}//end __construct()
}//end class
