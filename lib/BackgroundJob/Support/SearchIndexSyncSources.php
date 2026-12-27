<?php

/**
 * OpenRegister search index sync sources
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

/**
 * What the search index sync reads from and writes to: the database platform and the index.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SearchIndexSyncSources {
	/**
	 * Bundle the services.
	 *
	 * @param SearchIndexSyncPlatform $platform The database and app config.
	 * @param SearchIndexSyncIndex    $index    The index store and its sync state.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly SearchIndexSyncPlatform $platform,
		public readonly SearchIndexSyncIndex $index,
	) {
	}//end __construct()
}//end class
