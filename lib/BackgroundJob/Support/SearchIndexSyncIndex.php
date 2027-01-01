<?php

/**
 * OpenRegister search index sync index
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

use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;

/**
 * The search index the sync writes to and the state it keeps between runs.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SearchIndexSyncIndex {
	/**
	 * Bundle the services.
	 *
	 * @param SearchIndexStore $store Writes documents to the search index.
	 * @param SearchIndexState $state The sync state kept between runs.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly SearchIndexStore $store,
		public readonly SearchIndexState $state,
	) {
	}//end __construct()
}//end class
