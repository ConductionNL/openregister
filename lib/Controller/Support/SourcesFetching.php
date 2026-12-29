<?php

/**
 * OpenRegister sources fetching
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;

/**
 * The transport lookup and the harvest pipeline of the sources API.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesFetching {
	/**
	 * Bundle the services.
	 *
	 * @param SourceFetcherLookupInterface    $fetcherRegistry Resolves the transport for a source type
	 * @param HarvestPipelineServiceInterface $pipeline        Harvest pipeline orchestrator
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public readonly SourceFetcherLookupInterface $fetcherRegistry,
		public readonly HarvestPipelineServiceInterface $pipeline,
	) {
	}//end __construct()
}//end class
