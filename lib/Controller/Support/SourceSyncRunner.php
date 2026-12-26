<?php

/**
 * OpenRegister SourceSyncRunner
 *
 * Runs a manual sync of a source and records its outcome on the source.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCP\AppFramework\Http\JSONResponse;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Runs the harvest pipeline for one source and stores the sync status and date.
 *
 * Moved out of SourcesController unchanged.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourceSyncRunner {
	/**
	 * Constructor.
	 *
	 * @param SourcesControllerServices $services The sources controller services.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SourcesControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Run the sync and answer with its summary, or a 500 when it failed.
	 *
	 * @param Source                 $source  The source to sync.
	 * @param SourceFetcherInterface $fetcher The fetcher for the source's kind.
	 *
	 * @return JSONResponse The summary, or the failure.
	 */
	public function run(Source $source, SourceFetcherInterface $fetcher): JSONResponse {
		$executionId = (string) Uuid::v4();
		try {
			$summary = $this->services->domain->pipeline->run(new HarvestRun(source: $source, fetcher: $fetcher, executionId: $executionId));
			$this->record(source: $source, status: (string) ($summary['status'] ?? 'success'));
			return new JSONResponse(data: $summary);
		} catch (Throwable $e) {
			$this->record(source: $source, status: 'failed');
			return new JSONResponse(
				data: ['error' => $this->services->platform->l10n->t('Sync failed'), 'message' => $e->getMessage()],
				statusCode: 500
			);
		}//end try
	}//end run()

	/**
	 * Store the sync status and the current date on the source.
	 *
	 * @param Source $source The synced source.
	 * @param string $status The sync status.
	 *
	 * @return void
	 */
	private function record(Source $source, string $status): void {
		$source->setLastSyncStatus($status);
		$source->setLastSyncDate(new DateTime());
		$this->services->mappers->sourceMapper->update($source);
	}//end record()
}//end class
