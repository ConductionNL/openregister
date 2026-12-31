<?php

/**
 * OpenRegister sources domain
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

use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SourceService;

/**
 * The domain services of the sources API.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesDomain {

	/**
	 * Resolves the transport for a source type
	 *
	 * @var SourceFetcherLookupInterface
	 */
	public readonly SourceFetcherLookupInterface $fetcherRegistry;

	/**
	 * Harvest pipeline orchestrator
	 *
	 * @var HarvestPipelineServiceInterface
	 */
	public readonly HarvestPipelineServiceInterface $pipeline;

	/**
	 * Validates and writes sources and their flows (null: raw mapper writes)
	 *
	 * @var SourceService|null
	 */
	public readonly ?SourceService $sourceService;

	/**
	 * Starts a scheduled source's flow on "sync now" (null: inline run)
	 *
	 * @var StoredFlowWriterInterface|null
	 */
	public readonly ?StoredFlowWriterInterface $flows;

	/**
	 * Opens read-only DBAL connections for database sources
	 *
	 * @var DbalConnectionsInterface
	 */
	public readonly DbalConnectionsInterface $connectionFactory;

	/**
	 * Introspects a database source into a virtual register
	 *
	 * @var DatabaseIntrospectionInterface
	 */
	public readonly DatabaseIntrospectionInterface $introspectionService;

	/**
	 * Previews a query-backed schema's SQL
	 *
	 * @var QueryPreviewInterface
	 */
	public readonly QueryPreviewInterface $queryPreview;

	/**
	 * Bundle the services.
	 *
	 * @param SourcesHarvesting $harvesting Fetches and writes sources
	 * @param SourcesDatabase   $database   Reads database sources and previews their queries
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(SourcesHarvesting $harvesting, SourcesDatabase $database) {
		$this->fetcherRegistry      = $harvesting->fetching->fetcherRegistry;
		$this->pipeline             = $harvesting->fetching->pipeline;
		$this->sourceService        = $harvesting->writing->sourceService;
		$this->flows                = $harvesting->writing->flows;
		$this->connectionFactory    = $database->reading->connectionFactory;
		$this->introspectionService = $database->reading->introspectionService;
		$this->queryPreview         = $database->queryPreview;
	}//end __construct()
}//end class
