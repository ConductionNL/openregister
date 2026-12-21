<?php

/**
 * OpenRegister Dashboard Audit Totals
 *
 * The audit trail totals of one dashboard answer, read once per answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Audit trail totals for DashboardService: one grouped read per answer answers every
 * entry, the instance totals and the orphans; without it each scope is counted alone.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */
final class DashboardAuditTotals {

	/**
	 * Zero count and size.
	 */
	private const ZERO_TOTALS = ['total' => 0, 'size' => 0];

	/**
	 * The audit totals of the answer being built, by stored register then schema
	 * value; null outside an answer or when the grouped read failed.
	 *
	 * @var array<int|string, array<int|string, array{total: int, size: int}>>|null
	 */
	private ?array $auditPairTotals = null;

	/**
	 * Whether the audit pair memo holds every stored pair (one read over the
	 * whole table), so the instance totals and the orphans come from it too.
	 *
	 * @var boolean
	 */
	private bool $auditPairsCoverAll = false;

	/**
	 * Constructor.
	 *
	 * @param AuditReaderInterface $auditTrailMapper The audit trail read roles for log statistics.
	 * @param LoggerInterface      $logger           Logs a grouped read that is not available.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function __construct(
		private readonly AuditReaderInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Drop the answer's memo, so the next read counts each scope again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function forget(): void {
		$this->auditPairTotals    = null;
		$this->auditPairsCoverAll = false;
	}//end forget()

	/**
	 * The audit trail totals of a register and schema; null for either means all.
	 *
	 * @param int|null $registerId The register to count.
	 * @param int|null $schemaId   The schema to count.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function scopeTotals(?int $registerId, ?int $schemaId): array {
		return $this->totalsOf(scope: new AuditStatisticsScope(registerId: $registerId, schemaId: $schemaId));
	}//end scopeTotals()

	/**
	 * The audit trail totals of a scope. While an answer is built, a register's
	 * and a register/schema pair's totals come from the one grouped read made for
	 * the answer (sum over the register's schemas, or the pair's entry), instead
	 * of one COUNT query per entry; elsewhere, and for the instance totals, the
	 * scope is counted on its own.
	 *
	 * @param AuditStatisticsScope $scope The register and schema to count.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	private function totalsOf(AuditStatisticsScope $scope): array {
		if ($this->auditPairTotals !== null && $this->auditPairsCoverAll === true && $scope->registerId === null && $scope->schemaId === null) {
			return $this->sumAuditPairs(keep: static fn (): bool => true);
		}

		if ($this->auditPairTotals === null || $scope->registerId === null) {
			return self::sizeTotals(stats: $this->auditTrailMapper->statisticsTotals(scope: $scope));
		}

		$perSchema = ($this->auditPairTotals[(string) $scope->registerId] ?? []);
		if ($scope->schemaId !== null) {
			return ($perSchema[(string) $scope->schemaId] ?? self::ZERO_TOTALS);
		}

		$totals = self::ZERO_TOTALS;
		foreach ($perSchema as $pair) {
			$totals['total'] += $pair['total'];
			$totals['size'] += $pair['size'];
		}

		return $totals;
	}//end totalsOf()

	/**
	 * Read the audit totals of every stored pair in one grouped query, which then
	 * also answers the instance totals and the orphans; when that read is not
	 * available, the totals of the answer's registers in one grouped query.
	 *
	 * A failed read leaves the memo unset, so each entry counts its own scope as before.
	 *
	 * @param array<int, \OCA\OpenRegister\Db\Register> $registers The registers of the answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function readPairs(array $registers): void {
		$every = $this->auditTrailMapper->statisticsTotalsOfEveryPair();
		if ($every !== null) {
			$this->auditPairTotals = $every;
			$this->auditPairsCoverAll = true;
			return;
		}

		$ids = [];
		foreach ($registers as $register) {
			$ids[] = (int) $register->getId();
		}

		try {
			$this->auditPairTotals = $this->auditTrailMapper->statisticsTotalsPerPair(registerIds: $ids);
		} catch (Throwable $e) {
			// Not a failure of the answer: each entry counts its own scope instead.
			$this->auditPairTotals = null;
			$this->logger->debug(
				message: '[DashboardService] Audit totals per register and schema unavailable, counting per entry: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end readPairs()

	/**
	 * The audit totals of the rows outside every valid combination: from the
	 * every-pair memo when it is held (a row is valid only when both its stored
	 * register and schema equal a combination's ids, as the exclusion query
	 * compares them), else one count with an exclusion per combination.
	 *
	 * @param array<int, array{register: int, schema: int}> $valid The valid combinations.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function orphaned(array $valid): array {
		if ($this->auditPairTotals !== null && $this->auditPairsCoverAll === true) {
			$isValid = [];
			foreach ($valid as $combination) {
				$isValid[(string) $combination['register']][(string) $combination['schema']] = true;
			}

			return $this->sumAuditPairs(
				keep: static fn (string $register, string $schema): bool => isset($isValid[$register][$schema]) === false
			);
		}

		$logScope = new AuditStatisticsScope();
		$logScope->exclude = $valid;

		return self::sizeTotals(stats: $this->auditTrailMapper->statisticsTotals(scope: $logScope));
	}//end orphaned()

	/**
	 * The sum of the memoised audit pair totals that a filter keeps.
	 *
	 * @param callable(string, string): bool $keep Whether a stored register/schema pair counts.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	private function sumAuditPairs(callable $keep): array {
		$totals = self::ZERO_TOTALS;
		foreach (($this->auditPairTotals ?? []) as $register => $perSchema) {
			foreach ($perSchema as $schema => $pair) {
				if ($keep((string) $register, (string) $schema) === true) {
					$totals['total'] += $pair['total'];
					$totals['size'] += $pair['size'];
				}
			}
		}

		return $totals;
	}//end sumAuditPairs()

	/**
	 * The count and size of a mapper statistics row.
	 *
	 * @param array<string, mixed> $stats Row with total and size.
	 *
	 * @return array<string, mixed>
	 */
	private static function sizeTotals(array $stats): array {
		return [
			'total' => $stats['total'],
			'size' => $stats['size'],
		];
	}//end sizeTotals()
}//end class
