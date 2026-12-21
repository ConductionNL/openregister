<?php

/**
 * OpenRegister Sync Local Objects
 *
 * Reads, checks and writes the local object a sync record links to.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * The local object behind a sync record: found without an audit entry, checked against the caller's rights, written as the caller.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
class SyncLocalObjects {

	/**
	 * Constructor.
	 *
	 * @param HarvestImportServices $import The object service.
	 * @param SyncObjectRights      $rights Whether the caller may change a linked object.
	 */
	public function __construct(
		private readonly HarvestImportServices $import,
		private readonly SyncObjectRights $rights,
	) {
	}//end __construct()

	/**
	 * The record's local object, read without an audit entry; null when it has none or it is gone.
	 *
	 * @param Source     $source The source.
	 * @param SyncRecord $record The record.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function of(Source $source, SyncRecord $record): ?ObjectEntity {
		$uuid = trim((string)$record->getObjectUuid());
		if ($uuid === '') {
			return null;
		}

		try {
			return $this->import->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: $source->getTargetRegister(), schema: $source->getTargetSchema(), audit: false)
			);
		} catch (Throwable) {
			return null;
		}
	}//end of()

	/**
	 * Whether the caller may change the local object (or create one when there is none).
	 *
	 * @param Source            $source The source.
	 * @param ObjectEntity|null $local  The local object.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function mayChange(Source $source, ?ObjectEntity $local): bool {
		return $this->rights->mayChange(source: $source, local: $local);
	}//end mayChange()

	/**
	 * Whether the record links an object the caller may update; a record without one is not theirs to see.
	 *
	 * @param Source     $source The source.
	 * @param SyncRecord $record The record.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function mayUpdateLinked(Source $source, SyncRecord $record): bool {
		$local = $this->of(source: $source, record: $record);

		return $local !== null && $this->mayChange(source: $source, local: $local);
	}//end mayUpdateLinked()

	/**
	 * Write the payload into the source's target, over the local object when there is one.
	 *
	 * @param Source               $source  The source.
	 * @param array<string, mixed> $payload The object to write.
	 * @param ObjectEntity|null    $local   The local object, or null to create one.
	 *
	 * @return string The written object's uuid.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function write(Source $source, array $payload, ?ObjectEntity $local): string {
		$saved = $this->import->objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->getTargetRegister(), schema: $source->getTargetSchema()),
				uuid: $local?->getUuid()
			)
		);

		return (string)($saved->getUuid() ?? $local?->getUuid());
	}//end write()
}//end class
