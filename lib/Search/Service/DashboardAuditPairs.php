<?php

/**
 * The audit totals per register/schema pair the dashboard reads once per answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Holds the audit totals per register/schema pair for one dashboard answer, and answers a scope's
 * totals from them, or from one count when they are not held.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
 */
final class DashboardAuditPairs {

	private const ZERO_TOTALS = ['total' => 0, 'size' => 0];

	/**
	 * The audit totals per stored register and schema, or null when not read.
	 *
	 * @var array<int|string, array<int|string, array{total: int, size: int}>>|null
	 */
	private ?array $pairTotals = null;

	/**
	 * Whether the pair totals cover every pair, not only the listed registers'.
	 *
	 * @var bool
	 */
	private bool $coversAll = false;

	/**
	 * Pair totals read through the audit reader.
	 *
	 * @param AuditReaderInterface $auditTrailMapper The audit trail's statistics reads.
	 * @param LoggerInterface      $logger           Where an unavailable per-pair read is noted.
	 */
	public function __construct(
		private readonly AuditReaderInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Forget the pair totals, at the end of an answer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function forget(): void {
		$this->pairTotals = null;
		$this->coversAll  = false;
	}//end forget()

	/**
	 * Read the totals of every pair in one query, or else of the listed registers' pairs.
	 *
	 * @param array<int, \OCA\OpenRegister\Db\Register> $registers The registers the answer lists.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function read(array $registers): void {
		$every = $this->auditTrailMapper->statisticsTotalsOfEveryPair();
		if ($every !== null) {
			$this->pairTotals = $every;
			$this->coversAll  = true;
			return;
		}

		$this->readRegisterPairs(registers: $registers);
	}//end read()

	/**
	 * The audit totals of a register, a schema of it, or everything when both are null.
	 *
	 * @param int|null $registerId The register, or null for every register.
	 * @param int|null $schemaId   The schema, or null for every schema.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function totalsOf(?int $registerId, ?int $schemaId): array {
		return $this->totals(scope: new AuditStatisticsScope(registerId: $registerId, schemaId: $schemaId));
	}//end totalsOf()

	/**
	 * The audit totals of a scope: from the held pairs when they answer it, else one count.
	 *
	 * @param AuditStatisticsScope $scope The register/schema scope.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function totals(AuditStatisticsScope $scope): array {
		if ($this->pairTotals !== null && $this->coversAll === true && $scope->registerId === null && $scope->schemaId === null) {
			return $this->sum(keep: static fn (): bool => true);
		}

		if ($this->pairTotals === null || $scope->registerId === null) {
			return self::sizeTotals(stats: $this->auditTrailMapper->statisticsTotals(scope: $scope));
		}

		$perSchema = ($this->pairTotals[(string) $scope->registerId] ?? []);
		if ($scope->schemaId !== null) {
			return ($perSchema[(string) $scope->schemaId] ?? self::ZERO_TOTALS);
		}

		return $this->sum(keep: static fn (string $register): bool => $register === (string) $scope->registerId);
	}//end totals()

	/**
	 * The audit totals of the rows outside every valid combination: from the
	 * every-pair totals when they are held (a row is valid only when both its stored
	 * register and schema equal a combination's ids, as the exclusion query
	 * compares them), else one count with an exclusion per combination.
	 *
	 * @param array<int, array{register: int, schema: int}> $valid The valid combinations.
	 *
	 * @return array{total: int, size: int}
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 */
	public function orphanedTotals(array $valid): array {
		if ($this->pairTotals !== null && $this->coversAll === true) {
			$isValid = [];
			foreach ($valid as $combination) {
				$isValid[(string) $combination['register']][(string) $combination['schema']] = true;
			}

			return $this->sum(
				keep: static fn (string $register, string $schema): bool => isset($isValid[$register][$schema]) === false
			);
		}

		$logScope          = new AuditStatisticsScope();
		$logScope->exclude = $valid;

		return self::sizeTotals(stats: $this->auditTrailMapper->statisticsTotals(scope: $logScope));
	}//end orphanedTotals()

	/**
	 * Read the listed registers' pair totals; on failure hold none, so each entry counts its own scope.
	 *
	 * @param array<int, \OCA\OpenRegister\Db\Register> $registers The registers.
	 *
	 * @return void
	 */
	private function readRegisterPairs(array $registers): void {
		$ids = array_values(array_map(static fn ($register): int => (int) $register->getId(), $registers));

		try {
			$this->pairTotals = $this->auditTrailMapper->statisticsTotalsPerPair(registerIds: $ids);
		} catch (Throwable $e) {
			// Not a failure of the answer: each entry counts its own scope instead.
			$this->pairTotals = null;
			$this->logger->debug(
				message: '[DashboardService] Audit totals per register and schema unavailable, counting per entry: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end readRegisterPairs()

	/**
	 * The sum of the held pair totals that a filter keeps.
	 *
	 * @param callable(string, string): bool $keep Whether a stored register/schema pair counts.
	 *
	 * @return array{total: int, size: int}
	 */
	private function sum(callable $keep): array {
		$totals = self::ZERO_TOTALS;
		foreach (($this->pairTotals ?? []) as $register => $perSchema) {
			foreach ($perSchema as $schema => $pair) {
				if ($keep((string) $register, (string) $schema) === true) {
					$totals['total'] += $pair['total'];
					$totals['size']  += $pair['size'];
				}
			}
		}

		return $totals;
	}//end sum()

	/**
	 * The count and size of a mapper statistics row.
	 *
	 * @param array<string, mixed> $stats Row with total and size.
	 *
	 * @return array{total: int, size: int}
	 */
	private static function sizeTotals(array $stats): array {
		return ['total' => $stats['total'], 'size' => $stats['size']];
	}//end sizeTotals()
}//end class
