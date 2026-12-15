<?php

/**
 * FlowRunActivityInterface: per-flow activity read for flow lists.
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

/**
 * Per flow: the latest run and how many runs started since a moment.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunActivityInterface {

	/**
	 * Per flow: its most recent run and how many runs started since a moment.
	 *
	 * The read behind a flow list's "last run" and "runs this week" columns.
	 * Both halves apply the same visibility rule as {@see findAllRuns}, so the
	 * numbers a list shows never count a run its history would hide. Every
	 * requested flow gets an entry, a flow with no visible run included, so a
	 * caller can tell "never ran" from "not asked".
	 *
	 * @param FlowActivityWindow $window The flows to summarise and the moment to count from.
	 * @param FlowRunViewer      $viewer The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> Keyed by flow id.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function summarizeByFlow(FlowActivityWindow $window, FlowRunViewer $viewer): array;

	/**
	 * How many visible runs each flow started since a moment.
	 *
	 * @param FlowActivityWindow $window The flows to count and the moment to count from.
	 * @param FlowRunViewer      $viewer The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<string, int> Run count keyed by flow id; flows without runs are absent.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function countSinceByFlow(FlowActivityWindow $window, FlowRunViewer $viewer): array;

	/**
	 * The newest visible run of each flow, without its log or marking.
	 *
	 * Two queries rather than one per flow: the newest id per flow, then those
	 * rows. Only the columns a summary shows are read, so a list of a hundred
	 * flows never loads a hundred run logs.
	 *
	 * @param array<int, string> $flowIds The flows to read.
	 * @param FlowRunViewer      $viewer  The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<int, FlowRun> At most one run per flow.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function latestRunsByFlow(array $flowIds, FlowRunViewer $viewer): array;
}//end interface
