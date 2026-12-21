<?php

/**
 * OpenRegister Harvest Collisions
 *
 * Detects whether a harvested record collides with local data (a pre-existing claim, a local edit, a local delete) and asks the resolver what to do.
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

use Closure;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The D-7 collision check of one harvested record, and the resolver's decision on it.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-collisions-are-detected-by-edit-time-and-carry-a-reason-req-haf-006
 */
final class HarvestCollisions {

	/**
	 * Constructor.
	 *
	 * @param HarvestImportServices $services    Object reads and conflict resolution.
	 * @param Closure               $contentHash The pipeline's content hash: array<string, mixed> -> string.
	 */
	public function __construct(
		private readonly HarvestImportServices $services,
		private readonly Closure $contentHash,
	) {
	}//end __construct()

	/**
	 * The collision reason of an item and the local object it concerns.
	 *
	 * @param Source          $source The source.
	 * @param HarvestedRecord $item   The record being imported.
	 *
	 * @return array{0: string|null, 1: string|null} The reason (null: no collision) and the local object uuid (null: create).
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
	 * The resolver's decision for a collided item, by the strategy the source names for its conflict reason.
	 *
	 * @param Source          $source The source.
	 * @param HarvestedRecord $item   The collided record, its conflict reason already set.
	 *
	 * @return string The decision.
	 */
	public function collisionDecision(Source $source, HarvestedRecord $item): string {
		$resolver = $this->services->conflictResolver;
		$strategy = $resolver->strategyFor(
			source: $source,
			reason: (string)$item->record->getConflictReason(),
			externalId: (string)$item->record->getExternalId(),
			mapped: $item->mapped
		);

		return $resolver->resolve(strategy: $strategy, conflict: new SyncConflict(localChanged: true));
	}//end collisionDecision()

	/**
	 * The collision of a first sight: a pre-existing claim on its external id, or none (create).
	 *
	 * @param Source          $source The source.
	 * @param HarvestedRecord $item   The record being imported, with no tracked object.
	 *
	 * @return array{0: string|null, 1: string|null}
	 */
	private function claimCollision(Source $source, HarvestedRecord $item): array {
		$claim = (new HarvestClaimLookup(objectService: $this->services->objectService))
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
	 * @param SyncRecord|null                   $previous The tracked record.
	 * @param \OCA\OpenRegister\Db\ObjectEntity $local    The local object.
	 *
	 * @return bool
	 */
	private function editedLocally(?SyncRecord $previous, mixed $local): bool {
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

		return ($this->contentHash)($local->getObject()) !== $previous->getContentHash();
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
	 */
	private function localObject(Source $source, string $uuid): mixed {
		try {
			return (new WriteCause())->asLookup(fn () => $this->services->objectService->find(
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
}//end class
