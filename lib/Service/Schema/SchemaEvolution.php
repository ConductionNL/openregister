<?php

/**
 * SchemaEvolution: the one Core class behind SchemaEvolutionInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface;

/**
 * A thin facade over the schema versioning and migration services: each method calls
 * one of them with the same arguments, so order, checks and failures stay theirs.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class SchemaEvolution implements SchemaEvolutionInterface {

	/**
	 * Constructor.
	 *
	 * @param SchemaVersioningService         $versioning Classifies, versions and records changes.
	 * @param SchemaMigrationServiceInterface $migration  Migrates and rolls back objects.
	 */
	public function __construct(
		private readonly SchemaVersioningService $versioning,
		private readonly SchemaMigrationServiceInterface $migration,
	) {
	}//end __construct()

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
	public function classify(Schema $existing, IncomingDefinition $incoming): SchemaChangeSet {
		return $this->versioning->classify(existing: $existing, incoming: $incoming);
	}//end classify()

	/**
	 * Refuse an unacknowledged breaking change.
	 *
	 * @param int                $schemaId The schema.
	 * @param SchemaChangeRecord $record   The change.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function gateChange(int $schemaId, SchemaChangeRecord $record): void {
		$this->versioning->gateChange(schemaId: $schemaId, record: $record);
	}//end gateChange()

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
	public function nextVersion(Schema $existing, SchemaChangeSet $changeSet): string {
		return $this->versioning->nextVersion(existing: $existing, changeSet: $changeSet);
	}//end nextVersion()

	/**
	 * Write a change to the schema's changelog; null when nothing changed.
	 *
	 * @param int                $schemaId The schema.
	 * @param SchemaChangeRecord $record   The change.
	 *
	 * @return SchemaChangelog|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recordChange(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog {
		return $this->versioning->recordChange(schemaId: $schemaId, record: $record);
	}//end recordChange()

	/**
	 * Start migrating a schema's objects by a plan.
	 *
	 * @param MigrationRequest $request   The schema, register and plan.
	 * @param string|null      $startedBy The user who started it.
	 *
	 * @return SchemaRun
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function startMigration(MigrationRequest $request, ?string $startedBy=null): SchemaRun {
		return $this->migration->startMigration(request: $request, startedBy: $startedBy);
	}//end startMigration()

	/**
	 * Roll back a migration run.
	 *
	 * @param int         $runId     The migration run.
	 * @param string|null $startedBy The user who asked.
	 *
	 * @return SchemaRun
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function rollback(int $runId, ?string $startedBy=null): SchemaRun {
		return $this->migration->rollback(runId: $runId, startedBy: $startedBy);
	}//end rollback()
}//end class
