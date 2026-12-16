<?php

/**
 * SchemaChangeClassifierInterface: one role of SchemaEvolutionInterface.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;

/**
 * Classify an incoming schema definition, gate the change and name the next version.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface}, which extends it.
 */
interface SchemaChangeClassifierInterface {

	/**
	 * The changes an incoming definition makes to a schema, each classified.
	 *
	 * @param Schema             $existing The schema as stored.
	 * @param IncomingDefinition $incoming The incoming definition and its renames.
	 *
	 * @return SchemaChangeSet
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function classify(Schema $existing, IncomingDefinition $incoming): SchemaChangeSet;

	/**
	 * Refuse an unacknowledged breaking change.
	 *
	 * @param int                $schemaId The schema.
	 * @param SchemaChangeRecord $record   The change.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\BreakingSchemaChangeException When the change breaks and is not acknowledged.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function gateChange(int $schemaId, SchemaChangeRecord $record): void;

	/**
	 * The version a schema gets after a change set.
	 *
	 * @param Schema          $existing  The schema as stored.
	 * @param SchemaChangeSet $changeSet The classified changes.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function nextVersion(Schema $existing, SchemaChangeSet $changeSet): string;
}//end interface
