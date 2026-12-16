<?php

/**
 * FlowRunRetentionInterface: deletes runs that have outlived their retention.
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

/**
 * Deletes finished runs past their retention, or all runs of one flow.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunRetentionInterface {

	/**
	 * Delete terminal runs older than a cutoff, optionally for one flow only.
	 *
	 * Only TERMINAL runs are swept. A `queued` or `suspended` run is work that
	 * has not happened yet — a flow waiting on a timer can legitimately be
	 * older than the retention window, and deleting it would silently cancel
	 * it rather than expire its history.
	 *
	 * `$flowId` is what makes a per-flow override work: the sweep applies the
	 * instance cutoff to everything EXCEPT the flows declaring their own, then
	 * applies each of those flows' cutoff by id.
	 *
	 * @param DateTime $cutoff Runs updated before this are removed.
	 * @param string|null $flowId Restrict the deletion to one flow.
	 *
	 * @return array<int, string> The uuids of the deleted runs, so their step
	 *                            rows can be removed too.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function deleteTerminalOlderThan(DateTime $cutoff, ?string $flowId = null): array;

	/**
	 * Delete terminal runs older than a cutoff, EXCLUDING a set of flows.
	 *
	 * The instance-wide half of the sweep: every flow that does not declare its
	 * own retention.
	 *
	 * @param DateTime $cutoff Runs updated before this are removed.
	 * @param array<int, string> $excludeFlowIds Flow ids with their own retention.
	 *
	 * @return array<int, string> The uuids of the deleted runs.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function deleteTerminalOlderThanExcluding(DateTime $cutoff, array $excludeFlowIds): array;

	/**
	 * Delete every run of one flow, returning their uuids.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return array<int, string> The deleted runs' uuids.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function deleteByFlow(string $flowId): array;
}//end interface
