<?php

/**
 * OpenRegister Sync Record Resolver
 *
 * The conflict queue of a source and a person's resolution of each conflict.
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
use OCA\OpenRegister\Db\SyncRecordMapperInterface;

/**
 * Lists a source's records and resolves its conflicts under the caller's own rights.
 *
 * `mappedData` is the harvested item through the source's mapping with the
 * protected fields removed and the provenance set: exactly what
 * `use-harvested` would write. It is computed when the queue is read, so it
 * follows a mapping edited after the item was queued. A resolution writes as
 * the caller, so the audit trail names the person who decided, and appends
 * itself to the record's `resolutions`.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
class SyncRecordResolver {

	/**
	 * Keep the local object; the record becomes shadowed.
	 */
	public const ACTION_KEEP_LOCAL = 'keep-local';

	/**
	 * Write the harvested item; the record becomes imported.
	 */
	public const ACTION_USE_HARVESTED = 'use-harvested';

	/**
	 * Take each named field from the local or the harvested side; the record becomes imported.
	 */
	public const ACTION_MERGE = 'merge';

	/**
	 * Drop the harvested item; the record becomes rejected.
	 */
	public const ACTION_DISCARD = 'discard';

	/**
	 * Every resolution action.
	 */
	public const ACTIONS = [self::ACTION_KEEP_LOCAL, self::ACTION_USE_HARVESTED, self::ACTION_MERGE, self::ACTION_DISCARD];

	/**
	 * Constructor.
	 *
	 * @param SyncRecordMapperInterface $records    The sync records.
	 * @param SyncLocalObjects          $locals     The linked local object and whether the caller may change it.
	 * @param SyncMappedItem            $mapped     The harvested item mapped exactly as the import does.
	 * @param ConflictResolution        $resolution Validates and carries out one resolution as the caller.
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $records,
		private readonly SyncLocalObjects $locals,
		private readonly SyncMappedItem $mapped,
		private readonly ConflictResolution $resolution,
	) {
	}//end __construct()

	/**
	 * The source's latest record per external id, with mappedData on every conflict.
	 *
	 * @param Source          $source The source.
	 * @param SyncQueueFilter $filter The status to narrow to, and whether the caller sees every record.
	 *
	 * @return list<array<string, mixed>> The records.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function queue(Source $source, SyncQueueFilter $filter): array {
		$rows = [];
		foreach ($this->records->findLatestBySource(sourceId: (int)$source->getId(), status: $filter->status) as $record) {
			if ($filter->audience === QueueAudience::UpdatableOnly && $this->locals->mayUpdateLinked(source: $source, record: $record) === false) {
				continue;
			}

			$row = $record->jsonSerialize();
			if ($record->getStatus() === SyncRecordStatus::CONFLICT) {
				$row = array_replace($row, $this->mappedOf(source: $source, record: $record));
			}

			$rows[] = $row;
		}

		return $rows;
	}//end queue()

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
	public function mappedOf(Source $source, SyncRecord $record): array {
		return $this->mapped->of(source: $source, record: $record);
	}//end mappedOf()

	/**
	 * Resolve one conflict as the caller.
	 *
	 * @param ConflictCase  $conflict The source and the conflict.
	 * @param ResolutionAsk $ask      The action and fields, the caller, and whether it is part of a bulk resolution.
	 *
	 * @return SyncRecord The settled record.
	 *
	 * @throws ResolutionRefused 409 when the record is no conflict, 422 for a bad action, 403 when the caller may not change the object.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function resolve(ConflictCase $conflict, ResolutionAsk $ask): SyncRecord {
		$status = $this->resolution->settle(conflict: $conflict, ask: $ask);

		return $this->records->transitionStatus(record: $conflict->record, newStatus: $status);
	}//end resolve()
}//end class
