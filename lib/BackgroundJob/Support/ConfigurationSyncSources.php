<?php

/**
 * OpenRegister configuration sync sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Config\ConfigurationRecords;
use OCA\OpenRegister\Service\Config\ConfigurationSourceFetcher;

/**
 * The configuration records and the fetcher a configuration sync reads remote sources through.
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */
final class ConfigurationSyncSources {
	/**
	 * Bundle the services.
	 *
	 * @param ConfigurationRecords       $records       Configuration mapper and the service that imports them.
	 * @param ConfigurationSourceFetcher $sourceFetcher Fetches a configuration from its remote source.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function __construct(
		public readonly ConfigurationRecords $records,
		public readonly ConfigurationSourceFetcher $sourceFetcher,
	) {
	}//end __construct()
}//end class
