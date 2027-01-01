<?php

/**
 * OpenRegister search trail services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/search-trail-recording/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\SearchTrailRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * What records a search's trail: the settings that switch it, the recorder and the logger.
 *
 * @spec openspec/specs/search-trail-recording/spec.md
 */
final class SearchTrailServices {
	/**
	 * Bundle the services.
	 *
	 * @param SettingsServiceInterface     $settingsService    Reads the trail recording mode.
	 * @param SearchTrailRecorderInterface $searchTrailService Records the search trails (Compliance answers it).
	 * @param LoggerInterface              $logger             Logs a failure the search carries on from.
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function __construct(
		public readonly SettingsServiceInterface $settingsService,
		public readonly SearchTrailRecorderInterface $searchTrailService,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
