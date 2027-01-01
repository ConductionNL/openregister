<?php

/**
 * OpenRegister SourceMapperServices
 *
 * What a source mapper announces events through and reads its multitenancy settings from.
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

use OCA\OpenRegister\Kernel\Contracts\EntityEvents\SourceEventsInterface;
use OCP\IAppConfig;

/**
 * What a source mapper announces events through and reads its multitenancy settings from.
 */
final readonly class SourceMapperServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param SourceEventsInterface $entityEvents Announces source events.
	 * @param IAppConfig            $appConfig    App configuration, for the multitenancy settings.
	 */
	public function __construct(
		public SourceEventsInterface $entityEvents,
		public IAppConfig $appConfig,
	) {
	}//end __construct()
}//end class
