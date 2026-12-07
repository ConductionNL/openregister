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
use OCA\OpenRegister\Service\Deletion\RecordDestructionCommand;

/**
 * What a caller outside Core asks of a destruction (core.md section 3.2).
 *
 * Implemented by Service/Deletion/DestructionServices, the existing bundle of
 * the scope service and the recorder; each method delegates to one of them.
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
}//end interface
