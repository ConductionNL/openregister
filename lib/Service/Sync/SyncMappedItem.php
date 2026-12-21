<?php

/**
 * OpenRegister Sync Mapped Item
 *
 * The harvested item of a sync record as use-harvested would write it.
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

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use Throwable;

/**
 * Maps a record's harvested item through the source's mapping, with the protected fields removed and the provenance set.
 *
 * It is computed when asked, so it follows a mapping edited after the item was queued.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
class SyncMappedItem {

	/**
	 * Constructor.
	 *
	 * @param HarvestImportServices  $import   The mapping lookup.
	 * @param HarvestPipelineService $pipeline Maps and guards a harvested item exactly as the import does.
	 */
	public function __construct(
		private readonly HarvestImportServices $import,
		private readonly HarvestPipelineService $pipeline,
	) {
	}//end __construct()

	/**
	 * The harvested item as use-harvested would write it, or the mapping's failure.
	 *
	 * @param Source     $source The source.
	 * @param SyncRecord $record The record.
	 *
	 * @return array{mappedData: array<string, mixed>|null, mappingError?: string}
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function of(Source $source, SyncRecord $record): array {
		try {
			$mapping = null;
			if ($source->getMappingId() !== null) {
				$mapping = $this->import->mappingMapper->find($source->getMappingId());
			}

			return [
				'mappedData' => $this->pipeline->writablePayload(
					source: $source,
					mapping: $mapping,
					raw: ($record->getRawData() ?? []),
					externalId: (string)$record->getExternalId()
				),
			];
		} catch (Throwable $e) {
			return ['mappedData' => null, 'mappingError' => $e->getMessage()];
		}
	}//end of()

	/**
	 * The harvested item mapped to an object, refused when it cannot be mapped.
	 *
	 * @param ConflictCase $conflict The conflicting record and its source.
	 *
	 * @return array<string, mixed> The mapped item.
	 *
	 * @throws ResolutionRefused 422 when the mapping fails.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function orRefused(ConflictCase $conflict): array {
		$result = $this->of(source: $conflict->source, record: $conflict->record);
		if ($result['mappedData'] === null) {
			throw new ResolutionRefused(status: 422, message: 'The harvested item cannot be mapped: '.($result['mappingError'] ?? ''));
		}

		return $result['mappedData'];
	}//end orRefused()
}//end class
