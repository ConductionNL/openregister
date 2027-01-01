<?php

/**
 * Core port: carrying out and recording the destruction of an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;

/**
 * What a caller outside Core asks of a destruction (core.md section 3.2).
 *
 * Implemented by Service/Deletion/DestructionServices, the existing bundle of
 * the scope service and the recorder, with the destroy right and the retention
 * clocks for the refusal, and the object deleter for an approved destruction;
 * each method delegates to them.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectDestructionInterface {

	/**
	 * What destroying an object would take with it, without destroying anything.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return array<string, mixed> The scope and the counts.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function previewDestruction(ObjectEntity $object, ?Schema $schema): array;

	/**
	 * Carry out the declared destruction scope of an object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return array<string, mixed> The scope and what was destroyed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function destroyScope(ObjectEntity $object, ?Schema $schema): array;

	/**
	 * Write the record that survives a destruction.
	 *
	 * @param RecordDestructionCommand $command The destruction to record.
	 *
	 * @return array<string, mixed> The record as it was written.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recordDestruction(RecordDestructionCommand $command): array;

	/**
	 * The refusal that stops an object's destruction: the destroy right first, then the retention clocks.
	 *
	 * @param ObjectEntity $object The object about to be destroyed.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return DestructionRefusedException|null The first refusal, or null when none applies.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function destructionRefusal(ObjectEntity $object, ?Schema $schema): ?DestructionRefusedException;

	/**
	 * The refusal that stops a system destruction, where no person acts: the retention clocks only.
	 *
	 * The destroy right belongs to a signed-in caller, so a scheduled sweep asks this instead.
	 *
	 * @param ObjectEntity $object The object about to be destroyed.
	 *
	 * @return DestructionRefusedException|null The refusal, or null when none applies.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
	 */
	public function systemDestructionRefusal(ObjectEntity $object): ?DestructionRefusedException;

	/**
	 * Delete an object as an approved retention destruction.
	 *
	 * The delete runs as the system (no RBAC, no multitenancy filter) and inside
	 * the retention-destruction scope, so the guards that refuse a destruction
	 * outside an approved list let it through. A failed delete is thrown.
	 *
	 * @param ObjectDeletion $deletion The object's uuid, its register and schema, and whether the delete is permanent.
	 *
	 * @return bool Whether the object was deleted.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function delete(ObjectDeletion $deletion): bool;
}//end interface
