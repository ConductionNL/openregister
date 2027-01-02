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

use DateTime;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMigratorInterface;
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
	 * @param SchemaVersioningService            $versioning   Classifies, versions and records changes.
	 * @param SchemaMigrationServiceInterface    $migration    Migrates and rolls back objects.
	 * @param SchemaApplicationMigratorInterface $applications Moves schemas and registers to another application id.
	 */
	public function __construct(
		private readonly SchemaVersioningService $versioning,
		private readonly SchemaMigrationServiceInterface $migration,
		private readonly SchemaApplicationMigratorInterface $applications,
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
	#[\Override]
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
	#[\Override]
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
	#[\Override]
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
	#[\Override]
	public function recordChange(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog {
		return $this->versioning->recordChange(schemaId: $schemaId, record: $record);
	}//end recordChange()

	/**
	 * The newest breaking change recorded on a schema since a moment, or null when there is none.
	 *
	 * @param int      $schemaId The schema.
	 * @param DateTime $since    The earliest moment that counts.
	 *
	 * @return SchemaChangelog|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog {
		return $this->versioning->latestBreakingSince(schemaId: $schemaId, since: $since);
	}//end latestBreakingSince()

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
	#[\Override]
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
	#[\Override]
	public function rollback(int $runId, ?string $startedBy=null): SchemaRun {
		return $this->migration->rollback(runId: $runId, startedBy: $startedBy);
	}//end rollback()

	/**
	 * How many rows of a schema or register table an application owns.
	 *
	 * @param string $table       The table to count in (`openregister_schemas` or `openregister_registers`).
	 * @param string $application The owning application id.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function countOwnedBy(string $table, string $application): int {
		return $this->applications->countFor(table: $table, application: $application);
	}//end countOwnedBy()

	/**
	 * The schema slugs that would collide when an application's schemas move to another application id.
	 *
	 * @param string $from The current application id.
	 * @param string $to   The new application id.
	 *
	 * @return string[]
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function collidingSlugsOnRename(string $from, string $to): array {
		return $this->applications->collidingSlugs(from: $from, to: $to);
	}//end collidingSlugsOnRename()

	/**
	 * Move every schema and register of one application id to another, refused on a slug collision.
	 *
	 * @param string $from The current application id.
	 * @param string $to   The new application id.
	 *
	 * @return array{ok: bool, reason: string, collisions: string[], schemas: int, registers: int}
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function moveApplication(string $from, string $to): array {
		return $this->applications->migrate(from: $from, to: $to);
	}//end moveApplication()
}//end class
