<?php

/**
 * Writes a cascade restore: the root, its dependants and the relinks, in one transaction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use Throwable;

/**
 * Carries out a plan {@see CascadeRestoreService::preview()} made.
 *
 * Restores go through the object store, relinks through the patch path, so
 * each write is audited as an ordinary write. Any failure rolls back the
 * whole act.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreWriter {
	/**
	 * Constructor.
	 *
	 * @param CascadeRestoreStore $store The object store, the patch path and the transaction.
	 */
	public function __construct(
		private readonly CascadeRestoreStore $store,
	) {
	}//end __construct()

	/**
	 * Restore the root alone.
	 *
	 * @param ObjectEntity $root The soft-deleted object.
	 *
	 * @return CascadeRestoreResult A result with no dependants and no relinks.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreRoot(ObjectEntity $root): CascadeRestoreResult {
		$this->store->objects->restoreObject(uuid: (string)$root->getUuid());

		return new CascadeRestoreResult(dependants: [], relinked: 0);
	}//end restoreRoot()

	/**
	 * Restore the root, every `restore` item and every `relink` item, all or nothing.
	 *
	 * @param ObjectEntity       $root The soft-deleted object.
	 * @param CascadeRestorePlan $plan The classified cascade.
	 *
	 * @return CascadeRestoreResult What was restored and how many references were relinked.
	 *
	 * @throws Throwable Whatever a write threw, after the rollback.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreAll(ObjectEntity $root, CascadeRestorePlan $plan): CascadeRestoreResult {
		$this->store->db->beginTransaction();
		try {
			$result = $this->restorePlan(root: $root, plan: $plan);
			$this->store->db->commit();
		} catch (Throwable $failure) {
			$this->store->db->rollBack();
			throw $failure;
		}

		return $result;
	}//end restoreAll()

	/**
	 * Restore the root and the dependants the plan restores, and relink the survivors; the caller holds the transaction.
	 *
	 * @param ObjectEntity       $root The deleted root.
	 * @param CascadeRestorePlan $plan The confirmed plan.
	 *
	 * @return CascadeRestoreResult What was restored and relinked.
	 */
	private function restorePlan(ObjectEntity $root, CascadeRestorePlan $plan): CascadeRestoreResult {
		$this->store->objects->restoreObject(uuid: (string)$root->getUuid());
		$dependants = [];
		foreach ($plan->ofClass(class: CascadeRestoreService::CLASS_RESTORE) as $item) {
			$dependants[] = $this->store->objects->restoreObject(uuid: $item->subject->uuid);
		}

		$relinks = $plan->ofClass(class: CascadeRestoreService::CLASS_RELINK);
		foreach ($relinks as $item) {
			$this->relink(item: $item);
		}

		return new CascadeRestoreResult(dependants: $dependants, relinked: count($relinks), plan: $plan);
	}//end restorePlan()

	/**
	 * Put a cleared reference back through the patch path.
	 *
	 * @param CascadeRestoreItem $item A `relink` item.
	 *
	 * @return void
	 */
	private function relink(CascadeRestoreItem $item): void {
		$this->store->operations->patchObject(
			patch: new ObjectPatch(
				objectId: $item->subject->uuid,
				data: [(string)$item->relink->property => $item->relink->relinkTo],
				target: new ObjectFindTarget(register: $item->relink->register, schema: $item->relink->schemaRef)
			)
		);
	}//end relink()
}//end class
