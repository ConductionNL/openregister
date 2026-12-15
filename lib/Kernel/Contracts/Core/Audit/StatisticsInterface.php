<?php

/**
 * StatisticsInterface: Totals of the audit trail, per register/schema pair and per schema.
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

use OCA\OpenRegister\Db\AuditTrail;

/**
 * Totals of the audit trail, per register/schema pair and per schema.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface StatisticsInterface
{

	/**
	 * The number and total size of the audit trails in a scope.
	 *
	 * @param AuditTrail\AuditStatisticsScope $scope The register and schema (null for all) and the combinations to leave out.
	 *
	 * @return int[] Array containing total count and size of audit trails:
	 *               - total: Total number of audit trails
	 *               - size: Total size of all audit trails in bytes
	 *
	 * @psalm-return array{total: int, size: int}
	 */
	public function statisticsTotals(AuditTrail\AuditStatisticsScope $scope): array;

	/**
	 * Totals per register and schema for the given registers, in one grouped read.
	 *
	 * @param int[] $registerIds The register ids.
	 *
	 * @return array<int|string, array<int|string, array{total: int, size: int}>> Stored register value => stored schema value ('' when none) => totals.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function statisticsTotalsPerPair(array $registerIds): array;

	/**
	 * The audit totals of every stored register/schema pair in one grouped read,
	 * keyed by stored register value, then stored schema value ('' for none).
	 *
	 * @return array<int|string, array<int|string, array{total: int, size: int}>>|null Null when the read fails.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-1
	 */
	public function statisticsTotalsOfEveryPair(): ?array;

	/**
	 * Get detailed statistics for audit trails including action counts within timeframe
	 *
	 * @param AuditTrail\AuditStatisticsScope $scope The register and schema to filter by (each optional) and the hours to look
	 *                                    back for recent activity (default: 24).
	 *
	 * @return int[]
	 *
	 * @psalm-return array{total: int, creates: int, updates: int,
	 *     deletes: int, reads: int}
	 */
	public function detailedStatistics(AuditTrail\AuditStatisticsScope $scope): array;

	/**
	 * Get audit trail statistics grouped by schema for multiple schemas in a single query
	 *
	 * Returns per-schema statistics using GROUP BY instead of one query per schema.
	 * This replaces N individual statisticsTotals() calls with 1 query.
	 *
	 * @param int[] $schemaIds Array of schema IDs to get statistics for
	 *
	 * @return array<int, array{total: int, size: int}> Map of schemaId => statistics array
	 */
	public function getStatisticsGroupedBySchema(array $schemaIds): array;

}//end interface
