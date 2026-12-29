<?php

/**
 * OpenRegister harvest collision check.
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

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Whether a harvested item collides with a local object: it repeats an
 * earlier outcome, another object already claims it, its object was deleted
 * or edited locally since the last harvest write; and the source's decision
 * for a collision.
 *
 * Moved out of HarvestPipelineService unchanged.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class HarvestCollisionCheck {
	/**
	 * Use the harvest's object service and conflict resolver.
	 *
	 * @param HarvestImportServices $importServices The import collaborators.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		private readonly HarvestImportServices $importServices,
	) {
	}//end __construct()

	/**
	 * The status a record keeps when its content equals the tracked record's, or null.
	 *
	 * Unchanged content is `unchanged`; a record still waiting on a person
	 * (`conflict`) or settled by a strategy (`shadowed`, `rejected`) keeps that
	 * status until the upstream content changes, which is evaluated afresh.
	 *
	 * @param HarvestedRecord $item The record being imported.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function repeatedStatus(HarvestedRecord $item): ?string {
		$previous = $item->tracked;
		if ($previous === null || $previous->getContentHash() !== $item->hash) {
			return null;
		}

		$status = (string)$previous->getStatus();
		if (in_array($status, [SyncRecordStatus::CONFLICT, SyncRecordStatus::SHADOWED, SyncRecordStatus::REJECTED], true) === true) {
			$item->record->setConflictReason($previous->getConflictReason());
			return $status;
		}

		return SyncRecordStatus::UNCHANGED;
	}//end repeatedStatus()

	/**
	 * The collision reason of an item and the local object it concerns.
	 *
	 * @param Source          $source The source.
	 * @param HarvestedRecord $item   The record being imported.
	 *
	 * @return array{0: string|null, 1: string|null} The reason (null: no collision) and the local object uuid (null: create).
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function collisionOf(Source $source, HarvestedRecord $item): array {
		$trackedUuid = $item->trackedUuid();
		if ($trackedUuid === null) {
			return $this->claimCollision(source: $source, item: $item);
		}

		$local = $this->localObject(source: $source, uuid: $trackedUuid);
		if ($local === null) {
			return [SyncConflictResolver::REASON_LOCAL_DELETED, $trackedUuid];
		}

		if ($this->editedLocally(previous: $item->tracked, local: $local) === true) {
			return [SyncConflictResolver::REASON_LOCAL_EDITED, $trackedUuid];
		}

		return [null, $trackedUuid];
	}//end collisionOf()

	/**
	 * The collision of a first sight: a pre-existing claim on its external id, or none (create).
	 *
	 * @param Source          $source The source.
	 * @param HarvestedRecord $item   The record being imported, with no tracked object.
	 *
	 * @return array{0: string|null, 1: string|null}
	 */
	private function claimCollision(Source $source, HarvestedRecord $item): array {
		$claim = (new HarvestClaimLookup(objectService: $this->importServices->objectService))
			->claimingObject(source: $source, externalId: (string)$item->record->getExternalId());
		if ($claim !== null) {
			return [SyncConflictResolver::REASON_PRE_EXISTING_CLAIM, $claim];
		}

		return [null, null];
	}//end claimCollision()

	/**
	 * Whether the local object changed after the harvest last wrote it.
	 *
	 * The object's updated time against the record's lastAppliedAt; a record
	 * written before lastAppliedAt existed falls back to the content hash of
	 * the whole local object, once (the next write sets lastAppliedAt).
	 *
	 * @param SyncRecord|null                  $previous The tracked record.
	 * @param \OCA\OpenRegister\Db\ObjectEntity $local    The local object.
	 *
	 * @return bool
	 */
	private function editedLocally(SyncRecord|null $previous, mixed $local): bool {
		if ($previous === null) {
			return false;
		}

		$appliedAt = $previous->getLastAppliedAt();
		if ($appliedAt !== null) {
			$updated = $local->getUpdated();
			return ($updated instanceof \DateTimeInterface && $updated->getTimestamp() > $appliedAt->getTimestamp());
		}

		if ($previous->getContentHash() === null) {
			return false;
		}

		return $this->contentHash(data: $local->getObject()) !== $previous->getContentHash();
	}//end editedLocally()

	/**
	 * The local object a sync record links, read without an audit entry, or
	 * null when it no longer exists.
	 *
	 * Any other failure to read it propagates, so the item is recorded as an
	 * import error rather than read as deleted.
	 *
	 * @param Source $source The source, for the target register and schema.
	 * @param string $uuid   The object uuid.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|null The object, or null.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function localObject(Source $source, string $uuid): mixed {
		try {
			return (new WriteCause())->asLookup(fn () => $this->importServices->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(
					register: $source->getTargetRegister(),
					schema: $source->getTargetSchema(),
					audit: false
				)
			));
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end localObject()

	/**
	 * Deterministic content hash for change detection.
	 *
	 * @param array<string, mixed> $data The mapped record
	 *
	 * @return string A stable SHA-256 hash
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function contentHash(array $data): string {
		ksort($data);

		return hash('sha256', (string)json_encode($data));
	}//end contentHash()
}//end class
