<?php

/**
 * ActionCountsInterface: Counts of the audit trail per action, per object and per purpose, and the processing activities it names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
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

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;

/**
 * Counts of the audit trail per action, per object and per purpose, and the processing activities it names.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface ActionCountsInterface
{

	/**
	 * Chart data for audit trail actions over time
	 *
	 * @param AuditTrail\AuditStatisticsScope $scope The register and schema (null for all) and the `from`/`till` dates.
	 *
	 * @return ((int[]|string)[]|(int|string))[][]
	 *
	 * @psalm-return array{labels: list<array-key>,
	 *     series: list<array{data: list<int>, name: string}>}
	 */
	public function actionChartData(AuditTrail\AuditStatisticsScope $scope): array;

	/**
	 * Lifetime row counts per action, for the actions that start with a prefix
	 *
	 * An app that writes its own audit actions, such as portaliq's
	 * `portaliq.login`, counts them here in one grouped query instead of loading
	 * every row. The prefix is matched literally: `_` and `%` are not wildcards.
	 *
	 * @param string $prefix The action prefix, for example `portaliq.`.
	 *
	 * @return array<string, int> Keyed by the full action, e.g. ['portaliq.login' => 1204].
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function countByActionPrefix(string $prefix): array;

	/**
	 * Get lifetime audit trail counts grouped by action
	 *
	 * Unlike detailedStatistics(), which windows the per-action counts to
	 * the last N hours, this returns lifetime counts so the audit-trail page
	 * statistics line up with the (unwindowed) audit-trail list beside them.
	 * Keys are singular to match the audit-trail REST surface; the windowed
	 * dashboard surface uses plural keys.
	 *
	 * @param int|null $registerId Optional register ID to filter by
	 * @param int|null $schemaId Optional schema ID to filter by
	 *
	 * @return int[] Total plus a lifetime count per action. The total counts
	 *               every row, including rows whose action is outside the four
	 *               known ones.
	 *
	 * @psalm-return array{total: int, create: int, update: int,
	 *     delete: int, read: int}
	 */
	public function getActionCounts(?int $registerId = null, ?int $schemaId = null): array;

	/**
	 * Get action distribution data with percentages
	 *
	 * @param AuditTrail\AuditStatisticsScope $scope The register and schema to filter by (each optional) and the hours to look
	 *                                    back (default: 24).
	 *
	 * @return (int|mixed)[][][]
	 *
	 * @psalm-return array{actions: list<array{count: int, name: mixed}>}
	 */
	public function actionDistribution(AuditTrail\AuditStatisticsScope $scope): array;

	/**
	 * Get most active objects based on audit trail activity
	 *
	 * @param AuditTrail\AuditStatisticsScope $scope The register and schema to filter by (each optional), the number of results
	 *                                    (default: 10) and the hours to look back (default: 24).
	 *
	 * @return (int|mixed|string)[][][]
	 *
	 * @psalm-return array{objects: list<array{count: int, id: mixed, name: string}>}
	 */
	public function mostActiveObjects(AuditTrail\AuditStatisticsScope $scope): array;

	/**
	 * Count audit rows per purpose over a period.
	 *
	 * This is the report the doelbinding requirement exists for: "a month of
	 * queries under three purposes, each purpose carrying its own count". It
	 * groups on the `purpose` COLUMN rather than on the sealed copy in
	 * `result_summary`, because a `GROUP BY` inside a JSON document is not
	 * portable across the databases this app supports, which is exactly why
	 * the column exists.
	 *
	 * Rows with no purpose are counted too, under the key `null`. An
	 * unattributed read is a finding, not a row to hide from the report.
	 *
	 * @param DateTime|null $from Start of the period, inclusive.
	 * @param DateTime|null $to   End of the period, inclusive.
	 *
	 * @return array<string, int> Purpose code to count, unattributed rows under `null`.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function countByPurpose(?DateTime $from = null, ?DateTime $to = null): array;

	/**
	 * Get processing activities from audit trail entries.
	 *
	 * Groups audit trail entries by processing activity ID and returns
	 * summary statistics for each activity.
	 *
	 * @param string|null $organisationId Optional organisation filter
	 *
	 * @return array List of processing activity summaries
	 */
	public function getProcessingActivities(?string $organisationId = null): array;

}//end interface
