<?php

/**
 * ScheduledReportRunnerInterface: decide when a scheduled report is due and run it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTimeInterface;

/**
 * The two calls the background jobs make on a scheduled report: is it due, and run it.
 * ScheduledReportsInterface extends this, so ScheduledReportService is the one implementation.
 */
interface ScheduledReportRunnerInterface {

	/**
	 * Whether a report is due to run now.
	 *
	 * Catch-up-safe elapsed-period check per design.md: due when never run,
	 * or when at least a full schedule period has elapsed since the last run.
	 * Disabled reports are never due.
	 *
	 * @param ScheduledReportInterface $report The report to check.
	 * @param DateTimeInterface $now The reference time.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function isDue(ScheduledReportInterface $report, DateTimeInterface $now): bool;

	/**
	 * Execute a single scheduled report: export as the owner, deliver per
	 * `deliveryMode` (Files, email, or both), notify the owner, and persist
	 * the outcome. Never throws — all failures (including
	 * `ExportTooLargeException`) are caught, recorded on the report, and
	 * notified, so a caller (job or run-now) can iterate a batch without
	 * per-report try/catch of its own (though callers SHOULD still wrap
	 * this call for defence in depth — see ScheduledReportJob).
	 *
	 * The email leg is isolated from the Files leg: when `deliveryMode` is
	 * `both` and Files delivery succeeds but email fails, the run is marked
	 * `email_failed` (not `failed`) — the export WAS delivered, just not by
	 * every requested channel. When `deliveryMode` is `email` only and the
	 * email leg fails outright, the run is marked `failed` since nothing was
	 * delivered.
	 *
	 * @param ScheduledReportInterface $report The report to run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function runOne(ScheduledReportInterface $report): void;
}//end interface
