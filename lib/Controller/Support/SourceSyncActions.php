<?php

/**
 * SourceSyncActions: runs a manual sync of one source for the sources API.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Syncs one source through its flow or its type's fetcher, and records the outcome on it.
 *
 * Split out of SourcesController so the controller stays under the coupling limit.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourceSyncActions {

	/**
	 * Constructor.
	 *
	 * @param SourcesMappers  $mappers  The source mapper, to record the outcome.
	 * @param SourcesDomain   $domain   The flows, the fetcher registry and the harvest pipeline.
	 * @param SourcesPlatform $platform The translator for the error messages.
	 */
	public function __construct(
		private readonly SourcesMappers $mappers,
		private readonly SourcesDomain $domain,
		private readonly SourcesPlatform $platform,
	) {
	}//end __construct()

	/**
	 * Sync one source: through its flow when it names one, else through its type's fetcher.
	 *
	 * @param Source $source The source the caller may sync.
	 *
	 * @return JSONResponse The run id, the sync summary, or a 422 without a transport.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function sync(Source $source): JSONResponse {
		$flowId = trim((string)$source->getFlowId());
		$flows  = $this->domain->flows;
		if ($flowId !== '' && $flows !== null) {
			return $this->startFlow(flows: $flows, flowId: $flowId);
		}

		$fetcher = $this->domain->fetcherRegistry->get((string)$source->getType());
		if ($fetcher === null) {
			return $this->failure(message: $this->platform->l10n->t('No sync transport available for this source type'), status: 422);
		}

		return $this->runSync(source: $source, fetcher: $fetcher);
	}//end sync()

	/**
	 * Start a scheduled source's flow through its manual trigger.
	 *
	 * @param StoredFlowWriterInterface $flows  Starts the flow.
	 * @param string                    $flowId The source's flow.
	 *
	 * @return JSONResponse `{runId, flowId}` (202), or the refusal.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	private function startFlow(StoredFlowWriterInterface $flows, string $flowId): JSONResponse {
		try {
			$runId = $flows->startManual(uuid: $flowId);
		} catch (DoesNotExistException $exception) {
			return $this->failure(message: $this->platform->l10n->t('Not Found'), status: 404);
		} catch (Throwable $exception) {
			return new JSONResponse(
				data: ['error' => $this->platform->l10n->t('Sync failed'), 'message' => $exception->getMessage()],
				statusCode: 409
			);
		}

		return new JSONResponse(data: ['runId' => $runId, 'flowId' => $flowId], statusCode: 202);
	}//end startFlow()

	/**
	 * Run the harvest pipeline inline and record its outcome on the source.
	 *
	 * @param Source $source The source to sync.
	 * @param SourceFetcherInterface $fetcher The transport for its type.
	 *
	 * @return JSONResponse The sync summary, or a 500 when the run failed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Symfony Uid only offers Uuid generation as a static factory.
	 */
	private function runSync(Source $source, SourceFetcherInterface $fetcher): JSONResponse {
		$executionId = (string)Uuid::v4();

		try {
			$summary = $this->domain->pipeline->run(new HarvestRun(source: $source, fetcher: $fetcher, executionId: $executionId));
			$this->recordSync(source: $source, status: (string)($summary['status'] ?? 'success'));
			return new JSONResponse(data: $summary);
		} catch (Throwable $e) {
			$this->recordSync(source: $source, status: 'failed');
			return new JSONResponse(
				data: ['error' => $this->platform->l10n->t('Sync failed'), 'message' => $e->getMessage()],
				statusCode: 500
			);
		}//end try
	}//end runSync()

	/**
	 * Persist a sync outcome and its moment on the source.
	 *
	 * @param Source $source The synced source.
	 * @param string $status The outcome.
	 *
	 * @return void
	 */
	private function recordSync(Source $source, string $status): void {
		$source->setLastSyncStatus($status);
		$source->setLastSyncDate(new DateTime());
		$this->mappers->sourceMapper->update($source);
	}//end recordSync()

	/**
	 * A JSON error response.
	 *
	 * @param string $message The translated message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failure(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end failure()
}//end class
