<?php

/**
 * Shapes the response of a size recalculation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Search\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use DateTime;

/**
 * The report {@see DashboardSizes::calculate()} answers: scope, results and summary.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */
class SizeReport {
	/**
	 * The response of a size calculation.
	 *
	 * @param array<string, array{id: int, title: string|null}|null> $scope   The register and schema it covered.
	 * @param array<string, mixed>                                   $results The recalculation results.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function response(array $scope, array $results): array {
		return [
			'status' => 'success',
			'timestamp' => (new DateTime('now'))->format(format: 'c'),
			'scope' => $scope,
			'results' => $results,
			'summary' => [
				'total_processed' => $results['total']['processed'],
				'total_failed' => $results['total']['failed'],
				'success_rate' => $this->calculateSuccessRate(results: $results),
			],
		];
	}//end response()

	/**
	 * The id and title of a register or schema a calculation covered
	 *
	 * @param \OCA\OpenRegister\Db\Register|\OCA\OpenRegister\Db\Schema|null $entity The entity.
	 *
	 * @return array{id: int, title: string|null}|null The scope entry, or null when not narrowed.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function scopeEntry(\OCA\OpenRegister\Db\Register|\OCA\OpenRegister\Db\Schema|null $entity): ?array {
		if ($entity === null) {
			return null;
		}

		return [
			'id' => $entity->getId(),
			'title' => $entity->getTitle(),
		];
	}//end scopeEntry()

	/**
	 * Calculate success rate from results
	 *
	 * @param array<string, mixed> $results Results array with total processed and failed counts.
	 *
	 * @return float Success rate percentage.
	 */
	private function calculateSuccessRate(array $results): float {
		if ($results['total']['processed'] > 0) {
			$processed = $results['total']['processed'];
			$failed = $results['total']['failed'];
			return round(($processed - $failed) / $processed * 100, 2);
		}

		return 0.0;
	}//end calculateSuccessRate()
}//end class
