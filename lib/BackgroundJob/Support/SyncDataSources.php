<?php

/**
 * OpenRegister sync data sources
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

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Db\SyncEnabledSourcesInterface;

/**
 * The two source stores of the hourly data sync: the system-actor read of the
 * sync-enabled sources, and the store that saves each source's sync status.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final readonly class SyncDataSources {
	/**
	 * Bundle the stores.
	 *
	 * @param SourceMapperInterface<Source> $store   Saves a source's sync status.
	 * @param SyncEnabledSourcesInterface   $enabled The sources with sync switched on.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public SourceMapperInterface $store,
		public SyncEnabledSourcesInterface $enabled,
	) {
	}//end __construct()
}//end class
