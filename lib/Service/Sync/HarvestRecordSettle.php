<?php

/**
 * OpenRegister Harvest Record Settle
 *
 * Writes a harvested record's object and settles the sync record: imported, or not written (unchanged, conflict, shadowed, rejected).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Finds the tracking row a harvested record is compared against and settles the record's status.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final class HarvestRecordSettle {

	/**
	 * Constructor.
	 *
	 * @param SyncRecordMapperInterface $records Per-record tracking persistence.
	 * @param ObjectOperationsInterface $objects Writes the harvested objects.
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $records,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The earlier tracking row a fetched record is compared against (change detection), or null.
	 *
	 * @param SourceMapping $target The source and the mapping its records go through
	 * @param SyncRecord    $record The fetched record
	 *
	 * @return SyncRecord|null
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function trackedFor(SourceMapping $target, SyncRecord $record): ?SyncRecord {
		$previous = $this->records->findByExternalId(
			sourceId: (int)$target->source->getId(),
			externalId: (string)$record->getExternalId()
		);

		if ($previous !== null && $previous->getId() !== $record->getId()) {
			return $previous;
		}

		return null;
	}//end trackedFor()

	/**
	 * Write the item and settle it imported.
	 *
	 * @param Source          $source     The source.
	 * @param HarvestedRecord $item       The record being imported.
	 * @param string|null     $objectUuid The local object to update (null: create).
	 *
	 * @return string created or updated.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function writeAndSettle(Source $source, HarvestedRecord $item, ?string $objectUuid): string {
		$savedUuid = $this->writeObject(source: $source, item: $item, objectUuid: $objectUuid);
		$this->settleImported(item: $item, objectUuid: $savedUuid);
		if ($objectUuid !== null) {
			return 'updated';
		}

		return 'created';
	}//end writeAndSettle()
	/**
	 * Save the mapped object and return its uuid, falling back to the existing one.
	 *
	 * @param Source          $source     The source (target register and schema).
	 * @param HarvestedRecord $item       The record: its mapped data.
	 * @param string|null     $objectUuid The local object to update (null to create).
	 *
	 * @return string|null
	 */
	private function writeObject(Source $source, HarvestedRecord $item, ?string $objectUuid): ?string {
		$existingUuid = $objectUuid;
		$saved        = $this->objects->saveObject(
			object: $item->mapped,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->getTargetRegister(), schema: $source->getTargetSchema()),
				uuid: $existingUuid
			)
		);

		$savedUuid = $this->savedUuidOf(saved: $saved);
		if ($savedUuid === '') {
			return $existingUuid;
		}

		return $savedUuid;
	}//end writeObject()
	/**
	 * The uuid a saved entity reports, or '' when it reports none (or cannot).
	 *
	 * @param mixed $saved The saved entity.
	 *
	 * @return string
	 */
	private function savedUuidOf($saved): string {
		try {
			$candidate = $saved->getUuid();
		} catch (Throwable $e) {
			// Fall back to the existing uuid when the entity cannot report one.
			return '';
		}

		if (is_string($candidate) === true) {
			return $candidate;
		}

		return '';
	}//end savedUuidOf()

	/**
	 * Settle a record that was not written.
	 *
	 * @param HarvestedRecord $item       The record being imported.
	 * @param string          $status     The new status.
	 * @param string|null     $objectUuid The local object the record names (null: none).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function settleUnwritten(HarvestedRecord $item, string $status, ?string $objectUuid): void {
		$item->record->setContentHash($item->hash);
		$item->record->setObjectUuid($objectUuid);
		// No write: the last harvest write is still the one the previous record names.
		$item->record->setLastAppliedAt($item->tracked?->getLastAppliedAt());
		$this->records->transitionStatus(record: $item->record, newStatus: $status);
	}//end settleUnwritten()

	/**
	 * Settle a record that was written: it carries the saved object uuid.
	 *
	 * @param HarvestedRecord $item       The record being imported.
	 * @param string|null     $objectUuid The saved local object uuid.
	 *
	 * @return void
	 */
	private function settleImported(HarvestedRecord $item, ?string $objectUuid): void {
		$item->record->setContentHash($item->hash);
		$item->record->setObjectUuid($objectUuid);
		$item->record->setConflictReason(null);
		// The harvest's own write: a later local edit is one after this moment.
		$item->record->setLastAppliedAt(new DateTime());
		$this->records->transitionStatus(record: $item->record, newStatus: SyncRecordStatus::IMPORTED);
	}//end settleImported()
}//end class
