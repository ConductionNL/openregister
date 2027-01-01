<?php

/**
 * DestructionServices — the two collaborators that carry out a destruction and record it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Deletion
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * The declared scope a destruction carries out and the record that survives it.
 *
 * The guards that decide whether a destruction may happen (the destroy right
 * and the retention clocks) stay direct members of {@see DeletionServiceBundle}
 * so a reader sees them where they are used; they are here too only to answer
 * the port's refusal for callers outside Core, in the same order.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DestructionServices implements ObjectDestructionInterface {
	/**
	 * Wire the destruction collaborators.
	 *
	 * @param DestructionScopeService $scope        Previews and carries out the declared scope.
	 * @param DestructionRecorder     $recorder     Writes the record that survives the object.
	 * @param DestroyRightService     $destroyRight Whether this caller may destroy.
	 * @param RetentionClockService   $clocks       Whether the retention clocks allow it.
	 * @param ApprovedObjectDeleter   $approvedDeleter Deletes an object for an approved destruction, inside the
	 *                                                 retention-destruction scope; the container resolves its deleter.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly DestructionScopeService $scope,
		public readonly DestructionRecorder $recorder,
		private readonly DestroyRightService $destroyRight,
		private readonly RetentionClockService $clocks,
		private readonly ApprovedObjectDeleter $approvedDeleter=new ApprovedObjectDeleter(),
	) {
	}//end __construct()

	/**
	 * What destroying an object would take with it, as the scope service previews it.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return array<string, mixed> The scope and the counts.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function previewDestruction(ObjectEntity $object, ?Schema $schema): array {
		return $this->scope->preview(object: $object, schema: $schema);
	}//end previewDestruction()

	/**
	 * Carry out the declared destruction scope of an object through the scope service.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return array<string, mixed> The scope and what was destroyed.
	 *
	 * @throws DestructionRefusedException When the scope cannot be honoured.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function destroyScope(ObjectEntity $object, ?Schema $schema): array {
		return $this->scope->destroy(object: $object, schema: $schema);
	}//end destroyScope()

	/**
	 * Write the record that survives a destruction through the recorder.
	 *
	 * @param RecordDestructionCommand $command The destruction to record.
	 *
	 * @return array<string, mixed> The record as it was written.
	 *
	 * @throws DestructionRefusedException When the record cannot be written.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function recordDestruction(RecordDestructionCommand $command): array {
		return $this->recorder->recordDestruction(command: $command);
	}//end recordDestruction()

	/**
	 * The refusal that stops an object's destruction: the destroy right first, then the retention clocks.
	 *
	 * @param ObjectEntity $object The object about to be destroyed.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return DestructionRefusedException|null The first refusal, or null when none applies.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	#[\Override]
	public function destructionRefusal(ObjectEntity $object, ?Schema $schema): ?DestructionRefusedException {
		return ($this->destroyRight->refusalFor(object: $object, schema: $schema)
			?? $this->clocks->refusalFor(object: $object));
	}//end destructionRefusal()

	/**
	 * The refusal that stops a system destruction: the retention clocks, with no destroy right to ask.
	 *
	 * @param ObjectEntity $object The object about to be destroyed.
	 *
	 * @return DestructionRefusedException|null The refusal, or null when none applies.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	#[\Override]
	public function systemDestructionRefusal(ObjectEntity $object): ?DestructionRefusedException {
		return $this->clocks->refusalFor(object: $object);
	}//end systemDestructionRefusal()

	/**
	 * Delete an object as an approved retention destruction, as the system and inside the retention-destruction scope.
	 *
	 * @param ObjectDeletion $deletion The object's uuid, its register and schema, and whether the delete is permanent.
	 *
	 * @return bool Whether the object was deleted.
	 *
	 * @throws \LogicException When no object deleter is wired.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function delete(ObjectDeletion $deletion): bool {
		return $this->approvedDeleter->delete(deletion: $deletion);
	}//end delete()
}//end class
