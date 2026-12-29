<?php

/**
 * OpenRegister ObjectIndexMapperServices
 *
 * The app configuration and logger the object index mapper reads its settings from and reports through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The app configuration and logger the object index mapper reads its settings from and reports through.
 */
final readonly class ObjectIndexMapperServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IAppConfig      $appConfig App configuration.
	 * @param LoggerInterface $logger    Logger.
	 */
	public function __construct(
		public IAppConfig $appConfig,
		public LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
