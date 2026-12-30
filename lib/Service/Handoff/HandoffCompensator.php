<?php

/**
 * HandoffCompensator — undoing a handoff whose source update failed.
 *
 * Removes the target a failed run created and restores the source from its snapshot. Each
 * step logs and swallows its own failure (manual cleanup required), so compensation never throws.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The compensation steps of a failed handoff run.
 */
final class HandoffCompensator {
	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess $objects The handoff object access (object mapper, object service).
	 * @param HandoffProviders $providers The handoff providers (semantic type resolver).
	 * @param HandoffLedger $ledger The handoff ledger (logger).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffProviders $providers,
		private readonly HandoffLedger $ledger,
	) {
	}//end __construct()

	/**
	 * Compensate a partially-executed handoff so no partial state remains:
	 * hard-delete the created target row and (when the source was already
	 * mutated) restore the source object's pre-handoff data through the
	 * normal write path. Compensation is best-effort — a compensation
	 * failure is logged loudly but never masks the original error.
	 *
	 * @param HandoffTarget $target The created target object to remove, in its magic-table context.
	 * @param HandoffSourceRestore|null $restore The source to restore, when it was already mutated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Target create fails mid-handoff)
	 */
	public function compensate(
		HandoffTarget $target,
		?HandoffSourceRestore $restore = null,
	): void {
		$this->removeTarget(target: $target);
		if ($restore !== null) {
			$this->restoreSource(restore: $restore);
		}

	}//end compensate()

	/**
	 * Hard-delete the created target row (best-effort: a failure is logged, never thrown).
	 *
	 * @param HandoffTarget $target The created target object, in its magic-table context.
	 *
	 * @return void
	 */
	private function removeTarget(HandoffTarget $target): void {
		try {
			$writer = new HandoffProvenanceWriter(objects: $this->objects, providers: $this->providers);
			$this->objects->objectMapper->delete(entity: $writer->rawTarget(target: $target));
		} catch (\Throwable $e) {
			$this->reportStrandedTarget(target: $target, error: $e);
		}
	}//end removeTarget()

	/**
	 * Log a created target that compensation could not remove, for manual cleanup.
	 *
	 * @param HandoffTarget $target The target that stays behind.
	 * @param \Throwable    $error  Why it could not be removed.
	 *
	 * @return void
	 */
	private function reportStrandedTarget(HandoffTarget $target, \Throwable $error): void {
		$this->ledger->logger->error(
			message: '[HandoffService] Compensation could not remove the created target — manual cleanup required',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'target' => (string)$target->object->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end reportStrandedTarget()

	/**
	 * Restore the source object's pre-handoff data through the normal write path
	 * (best-effort: a failure is logged, never thrown).
	 *
	 * @param HandoffSourceRestore $restore The source, its snapshot and its register/schema references.
	 *
	 * @return void
	 */
	private function restoreSource(HandoffSourceRestore $restore): void {
		try {
			$this->saveSnapshot(restore: $restore);
		} catch (\Throwable $e) {
			$this->ledger->logger->error(
				message: '[HandoffService] Compensation could not restore the source object — manual review required',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'source' => (string)$restore->source->getUuid(),
					'error' => $e->getMessage(),
				]
			);
		}//end try
	}//end restoreSource()

	/**
	 * Save the source's pre-handoff snapshot through the normal write path.
	 *
	 * @param HandoffSourceRestore $restore The source, its snapshot and its register/schema references.
	 *
	 * @return void
	 */
	private function saveSnapshot(HandoffSourceRestore $restore): void {
		$this->objects->objectService->saveObject(
			object: $restore->snapshot,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $restore->registerRef, schema: $restore->schemaRef),
				uuid: (string)$restore->source->getUuid()
			)
		);
	}//end saveSnapshot()
}//end class
