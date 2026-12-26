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

use DateTime;

/**
 * Per flow: the latest run and how many runs started since a moment.
 *
 * The two reads behind a flow summary; {@see FlowRun\FlowRunActivitySummary}
 * puts them together.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunActivityInterface {

	/**
	 * How many visible runs each flow started since a moment.
	 *
	 * The count half of a flow summary ({@see FlowRun\FlowRunActivitySummary}).
	 *
	 * @param array<int, string> $flowIds The flows to count.
	 * @param DateTime           $since   The moment to count from.
	 * @param FlowRunViewer      $viewer  The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<string, int> Run count keyed by flow id; flows without runs are absent.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function countSinceByFlow(array $flowIds, DateTime $since, FlowRunViewer $viewer): array;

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
