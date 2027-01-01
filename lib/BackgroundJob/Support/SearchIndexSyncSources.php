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

use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexObjectTables;

/**
 * What the search index sync reads from and writes to: the object tables and the index.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SearchIndexSyncSources {
	/**
	 * Bundle the services.
	 *
	 * @param SearchIndexObjectTables $objectTables The object tables the index covers.
	 * @param SearchIndexSyncIndex    $index        The index store and its sync state.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly SearchIndexObjectTables $objectTables,
		public readonly SearchIndexSyncIndex $index,
	) {
	}//end __construct()
}//end class
