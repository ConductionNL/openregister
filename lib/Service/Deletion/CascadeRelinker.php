<?php

/**
 * Writes a cascade restore: brings dependants back and re-links survivors.
 *
 * Split out of CascadeRestoreService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * Applies the restore and relink items of a plan.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class CascadeRelinker {

	/**
	 * Constructor.
	 *
	 * @param CascadeRestoreStore $store The object store and the patch path a relink writes through.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function __construct(
		private readonly CascadeRestoreStore $store,
	) {
	}//end __construct()

	/**
	 * Restore every dependant the plan classes `restore`.
	 *
	 * @param CascadeRestorePlan $plan The plan.
	 *
	 * @return list<mixed> The restored dependants.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreDependants(CascadeRestorePlan $plan): array {
		$dependants = [];
		foreach ($plan->ofClass(class: CascadeRestoreService::CLASS_RESTORE) as $item) {
			$dependants[] = $this->store->objects->restoreObject(uuid: $item->subject->uuid);
		}

		return $dependants;
	}//end restoreDependants()

	/**
	 * Put back every reference the plan classes `relink`.
	 *
	 * @param CascadeRestorePlan $plan The plan.
	 *
	 * @return int How many references were put back.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function relinkAll(CascadeRestorePlan $plan): int {
		$relinks = $plan->ofClass(class: CascadeRestoreService::CLASS_RELINK);
		foreach ($relinks as $item) {
			$this->relink(item: $item);
		}

		return count($relinks);
	}//end relinkAll()

	/**
	 * Put one cleared reference back through the patch path, so validation, events and the audit apply.
	 *
	 * @param CascadeRestoreItem $item A relink item.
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

	/**
	 * Restore the root, its dependants and its references in one transaction; any failure rolls all of it back.
	 *
	 * @param ObjectEntity       $root The soft-deleted object.
	 * @param CascadeRestorePlan $plan Its plan, not forbidden.
	 *
	 * @return CascadeRestoreResult The dependants brought back and the references put back.
	 *
	 * @throws CascadeRestoreRefusedException 403 when one object may not be restored.
	 * @throws Throwable When a write fails; nothing is kept.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreInOneTransaction(ObjectEntity $root, CascadeRestorePlan $plan): CascadeRestoreResult {
		$this->refuseWhenForbidden(plan: $plan);

		$this->store->db->beginTransaction();
		try {
			$this->store->objects->restoreObject(uuid: (string)$root->getUuid());
			$dependants = $this->restoreDependants(plan: $plan);
			$relinked   = $this->relinkAll(plan: $plan);
			$this->store->db->commit();
		} catch (Throwable $failure) {
			$this->store->db->rollBack();
			throw $failure;
		}

		return new CascadeRestoreResult(dependants: $dependants, relinked: $relinked, plan: $plan);
	}//end restoreInOneTransaction()

	/**
	 * Refuse a plan that holds an object the caller may not restore.
	 *
	 * @param CascadeRestorePlan $plan The plan.
	 *
	 * @return void
	 *
	 * @throws CascadeRestoreRefusedException 403 when one object may not be restored.
	 */
	private function refuseWhenForbidden(CascadeRestorePlan $plan): void {
		if ($plan->isForbidden() === true) {
			throw CascadeRestoreRefusedException::forbidden(plan: $plan);
		}
	}//end refuseWhenForbidden()
}//end class
