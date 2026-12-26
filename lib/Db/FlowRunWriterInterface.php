<?php

/**
 * FlowRunWriterInterface: writes of a run row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCP\AppFramework\Db\Entity;

/**
 * Writes of a run row: the QBMapper writes and the narrow liveness and version updates.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunWriterInterface {

	/**
	 * Update, announcing terminality.
	 *
	 * This is the ONE choke point every terminal status write passes — the
	 * engine's persist, the worker's failure paths and the stale-run reaper
	 * all land here — so the terminal event is dispatched from it rather
	 * than from each of those sites, where a new failure path could forget
	 * it. The event can therefore fire more than once for one run; its
	 * listeners are idempotent by contract (see the event's docblock).
	 *
	 * Dispatched AFTER the row is persisted: a listener that reads the run
	 * back must see the terminal status it was told about.
	 *
	 * @param FlowRun $entity The run to update.
	 *
	 * @return FlowRun The updated run.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-that-has-become-moot-is-terminated-not-orphaned
	 */
	public function update(Entity $entity): FlowRun;

	/**
	 * Insert through the mapper (QBMapper).
	 *
	 * @param FlowRun $entity The entity.
	 *
	 * @return FlowRun The stored entity.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Delete through the mapper (QBMapper).
	 *
	 * @param FlowRun $entity The entity.
	 *
	 * @return FlowRun The stored entity.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * InsertOrUpdate through the mapper (QBMapper).
	 *
	 * @param FlowRun $entity The entity.
	 *
	 * @return FlowRun The stored entity.
	 */
	public function insertOrUpdate(Entity $entity): Entity;

	/**
	 * Mark a running run as still alive.
	 *
	 * The stale reaper fails any run left `running` with an `updated` older than
	 * its threshold, on the stated premise that "a pass that is still going has
	 * touched its row far more recently than this". Nothing made that true:
	 * `updated` was written once when the run entered `running` and not again
	 * until it finished, so the reaper was not measuring liveness at all — it was
	 * measuring how long the run had been going. Any walk longer than the
	 * threshold was failed underneath a healthy executor, which then carried on
	 * and completed. Measured on the dev instance at low load: a run started
	 * 09:00:56 was marked abandoned 09:20:03 and went on to import every record.
	 *
	 * This is the write that makes the premise true. It is deliberately a narrow
	 * UPDATE rather than an entity save: the executor holds a FlowRun loaded
	 * before the walk, and persisting that would write back its whole stale row.
	 *
	 * @param string $uuid The run uuid.
	 * @param DateTime $when The moment to record.
	 *
	 * @return boolean Whether a running row was updated.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function touch(string $uuid, DateTime $when): bool;

	/**
	 * Pin every still-movable run of a flow that has no version yet.
	 *
	 * The upgrade path. Deliberately scoped to `flow_version IS NULL` so it is
	 * idempotent — a second pass matches nothing — and to ACTIVE runs, so a
	 * terminal run from before versioning keeps its null rather than being
	 * told, retrospectively, that it executed version 1.
	 *
	 * @param string  $flowUuid The flow.
	 * @param integer $version  The version to pin.
	 *
	 * @return integer The number of runs pinned.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function pinUnversionedActive(string $flowUuid, int $version): int;
	/**
	 * Write a run's `subjects` column alone, by id.
	 *
	 * A narrow UPDATE rather than {@see update()}: a repair that records a
	 * subject on a finished run must not dispatch that run's terminal event a
	 * second time, and must not write back columns it never read.
	 *
	 * @param FlowRun $run The run, with its id and subjects set.
	 *
	 * @return boolean Whether a row was updated.
	 *
	 * @spec openspec/specs/flow-run-subjects/spec.md
	 */
	public function writeSubjects(FlowRun $run): bool;

	/**
	 * One page of the runs that fired on an object and have no subjects yet, by ascending id.
	 *
	 * The read behind the run-subject repair step. The filter is in SQL, so an
	 * instance that was seeded before reads no row, and the page is keyset
	 * (`id > $afterId`), so a run written while the step pages neither shifts a
	 * page nor is read twice.
	 *
	 * @param integer            $afterId The last id of the previous page; 0 for the first page.
	 * @param integer            $limit   The page size.
	 * @param array<int, string> $columns The columns to read.
	 *
	 * @return array<int, FlowRun> The runs, ordered by id.
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 */
	public function findUnseededSubjectRuns(int $afterId, int $limit, array $columns): array;
}//end interface
