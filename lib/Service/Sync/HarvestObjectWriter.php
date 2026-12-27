<?php

/**
 * OpenRegister harvest object writer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

namespace OCA\OpenRegister\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Writes a harvested item's object into the source's target register and
 * schema, and records the item IMPORTED with the moment of that write.
 *
 * Moved out of HarvestPipelineService unchanged.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class HarvestObjectWriter {
	/**
	 * Use the sync records and the object service.
	 *
	 * @param SyncRecordMapperInterface $syncRecordMapper The sync records.
	 * @param HarvestImportServices     $importServices   The import collaborators.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $syncRecordMapper,
		private readonly HarvestImportServices $importServices,
	) {
	}//end __construct()

	/**
	 * Write the item and settle it imported.
	 *
	 * @param Source          $source     The source.
	 * @param HarvestedRecord $item       The record being imported.
	 * @param string|null     $objectUuid The local object to update (null: create).
	 *
	 * @return string created or updated.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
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
		$this->syncRecordMapper->transitionStatus(record: $item->record, newStatus: SyncRecordStatus::IMPORTED);
	}//end settleImported()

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
		$saved        = $this->importServices->objectService->saveObject(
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
}//end class
