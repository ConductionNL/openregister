<?php

/**
 * OpenRegister sync data services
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
use OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SyncScheduleInterface;

/**
 * The sources, their schedule, their fetchers and the harvest pipeline of the hourly data sync.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final readonly class SyncDataServices {
	/**
	 * Bundle the services.
	 *
	 * @param SourceMapperInterface<Source>   $sourceMapper    Source store.
	 * @param SyncScheduleInterface           $scheduleService Selects the due sources.
	 * @param SourceFetcherLookupInterface    $fetcherRegistry Fetcher per source type.
	 * @param HarvestPipelineServiceInterface $pipeline        Runs one harvest.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public SourceMapperInterface $sourceMapper,
		public SyncScheduleInterface $scheduleService,
		public SourceFetcherLookupInterface $fetcherRegistry,
		public HarvestPipelineServiceInterface $pipeline,
	) {
	}//end __construct()

	/**
	 * Run one harvest of a source through the pipeline.
	 *
	 * @param Source                 $source      The source to sync.
	 * @param SourceFetcherInterface $fetcher     The fetcher for its type.
	 * @param string                 $executionId The id of this harvest run.
	 *
	 * @return array The pipeline's summary.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function harvest(Source $source, SourceFetcherInterface $fetcher, string $executionId): array {
		return $this->pipeline->run(
			new HarvestRun(source: $source, fetcher: $fetcher, executionId: $executionId, since: $this->syncSince(source: $source))
		);
	}//end harvest()

	/**
	 * Where a harvest resumes: the source's sync token, else its last sync date.
	 *
	 * @param Source $source The source to sync.
	 *
	 * @return string|null Null for a source never synced.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	private function syncSince(Source $source): ?string {
		$since = null;
		if ($source->getLastSyncToken() !== null) {
			$since = $source->getLastSyncToken();
		} elseif ($source->getLastSyncDate() !== null) {
			$since = $source->getLastSyncDate()->format('c');
		}

		return $since;
	}//end syncSince()
}//end class
