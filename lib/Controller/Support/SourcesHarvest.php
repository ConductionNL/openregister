<?php

/**
 * OpenRegister sources harvest services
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
 * The services the sources API harvests with: the transport for a source type and the pipeline that runs it.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesHarvest {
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
