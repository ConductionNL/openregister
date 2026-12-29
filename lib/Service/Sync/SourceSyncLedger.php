<?php

/**
 * OpenRegister SourceSyncLedger
 *
 * Finds the source a harvest runs for and records its last sync status and date.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Db\SourceMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The sources a harvest reads and writes back to: the lookup by uuid or id, and the last sync
 * status and date, whose failed write is logged and never thrown.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
class SourceSyncLedger {

	/**
	 * Constructor.
	 *
	 * @param SourceMapperInterface<Source> $sources The sources.
	 * @param LoggerInterface               $logger  Logs a last-sync write that failed.
	 */
	public function __construct(
		private readonly SourceMapperInterface $sources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The source a harvest runs for, across every organisation.
	 *
	 * @param string $sourceId The uuid or id of the source.
	 *
	 * @return SourceInterface|null The source, or null when there is none.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function find(string $sourceId): ?SourceInterface {
		return $this->sources->findForSystem(sourceId: $sourceId);
	}//end find()

	/**
	 * Record the last sync status and date; a failed write is logged, never thrown.
	 *
	 * @param Source $source The source.
	 * @param string $status The status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function record(Source $source, string $status): void {
		$source->setLastSyncStatus($status);
		$source->setLastSyncDate(new DateTime());
		try {
			$this->sources->update($source);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[HarvestSourceNode] Could not record the last sync on source '.$source->getUuid().': '.$e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end record()
}//end class
