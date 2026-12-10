<?php

/**
 * Core port: classify, version and record a schema change, and migrate or roll back its objects.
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

use DateTime;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;

/**
 * What a caller outside Core asks of schema evolution (core.md section 3.2).
 *
 * Implemented by Service/Schema/SchemaEvolution, which delegates to SchemaVersioningService
 * and SchemaMigrationService.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaEvolutionInterface {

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
	public function recordChange(int $schemaId, SchemaChangeRecord $record): ?SchemaChangelog;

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
	public function latestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog;

	/**
	 * Start migrating a schema's objects by a plan.
	 *
	 * @param MigrationRequest $request   The schema, register and plan.
	 * @param string|null      $startedBy The user who started it.
	 *
	 * @return SchemaRun
	 *
	 * @throws \OCA\OpenRegister\Exception\SchemaRunConcurrencyException When a run is already active.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function startMigration(MigrationRequest $request, ?string $startedBy=null): SchemaRun;

	/**
	 * Roll back a migration run.
	 *
	 * @param int         $runId     The migration run.
	 * @param string|null $startedBy The user who asked.
	 *
	 * @return SchemaRun
	 *
	 * @throws \OCA\OpenRegister\Exception\SchemaRunConcurrencyException When the run was already rolled back.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function rollback(int $runId, ?string $startedBy=null): SchemaRun;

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
	public function countOwnedBy(string $table, string $application): int;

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
	public function collidingSlugsOnRename(string $from, string $to): array;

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
	public function moveApplication(string $from, string $to): array;
}//end interface
