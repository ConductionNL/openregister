<?php

/**
 * OpenRegister ReportStatisticsResolver
 *
 * The data of a report widget in `statistics` mode, for a server-side render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Resolves `dataSource.mode: statistics` widgets for exports (xlsx, pdf, ...).
 *
 * The live dashboard reads these widgets from the audit-trail statistics
 * endpoints, which answer administrators only: per-register activity volumes
 * are a reconnaissance signal across tenants. A server-side render keeps that
 * rule: it resolves a statistics widget only while an administrator is signed
 * in, and leaves it empty ("No data available") for anyone else and for a
 * render without a user, exactly as the live view does for them.
 *
 * Each endpoint and scope is read once per request, so a dashboard with several
 * widgets on the same statistics does not query them again.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
class ReportStatisticsResolver {
	/**
	 * Statistics already read in this request, by endpoint and scope.
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $memo = [];

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrails The audit-trail statistics.
	 * @param IUserSession              $session     Who the render runs as.
	 * @param IGroupManager             $groups      Whether they administer.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrails,
		private readonly IUserSession $session,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The data of one statistics data source, or null when it names no known
	 * endpoint, its scope is not a register/schema id, or the render does not
	 * run as an administrator.
	 *
	 * @param array<string, mixed> $dataSource The widget's data source.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	public function resolve(array $dataSource): ?array {
		$endpoint = (string)($dataSource['endpoint'] ?? '');
		$scope = $this->scopeOf(dataSource: $dataSource);
		if ($scope === null || $this->runsAsAdmin() === false) {
			return null;
		}

		$key = $endpoint . '|' . ($scope->registerId ?? '') . '|' . ($scope->schemaId ?? '');
		if (array_key_exists($key, $this->memo) === false) {
			$this->memo[$key] = $this->statisticsOf(endpoint: $endpoint, scope: $scope);
		}

		return $this->memo[$key];
	}//end resolve()

	/**
	 * Read one endpoint's statistics.
	 *
	 * @param string               $endpoint The endpoint the widget names.
	 * @param AuditStatisticsScope $scope    Its register/schema scope.
	 *
	 * @return array<string, mixed>|null Null for an endpoint this resolver does not know.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	private function statisticsOf(string $endpoint, AuditStatisticsScope $scope): ?array {
		if ($endpoint === 'audit-trail/statistics') {
			return $this->auditTrails->getActionCounts(registerId: $scope->registerId, schemaId: $scope->schemaId);
		}

		if ($endpoint === 'audit-trail/action-chart-data') {
			return ['groups' => $this->seriesTotals(chart: $this->auditTrails->actionChartData(scope: $scope))];
		}

		return null;
	}//end statisticsOf()

	/**
	 * A time chart's series as one group per series, valued at its total:
	 * the export tables show a key and a value, not a time axis.
	 *
	 * @param array<string, mixed> $chart The chart: `labels` and `series` of `{name, data}`.
	 *
	 * @return array<int, array{key: string, value: int|float}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	private function seriesTotals(array $chart): array {
		$groups = [];
		foreach (($chart['series'] ?? []) as $series) {
			if (is_array($series) === false) {
				continue;
			}

			$values = array_filter((array)($series['data'] ?? []), 'is_numeric');
			$groups[] = ['key' => (string)($series['name'] ?? ''), 'value' => array_sum($values)];
		}

		return $groups;
	}//end seriesTotals()

	/**
	 * The register/schema scope of a data source. Absent means all; anything
	 * but a whole number (a slug) answers null, so an unreadable scope never
	 * widens to every register.
	 *
	 * @param array<string, mixed> $dataSource The widget's data source.
	 *
	 * @return AuditStatisticsScope|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	private function scopeOf(array $dataSource): ?AuditStatisticsScope {
		$ids = [];
		foreach (['register', 'schema'] as $field) {
			$value = $dataSource[$field] ?? null;
			if ($value === null || $value === '') {
				$ids[$field] = null;
				continue;
			}

			if (is_int($value) === false && (is_string($value) === false || ctype_digit($value) === false)) {
				return null;
			}

			$ids[$field] = (int)$value;
		}

		return new AuditStatisticsScope(registerId: $ids['register'], schemaId: $ids['schema']);
	}//end scopeOf()

	/**
	 * Whether the render runs as a signed-in administrator.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	private function runsAsAdmin(): bool {
		$user = $this->session->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groups->isAdmin($user->getUID());
	}//end runsAsAdmin()
}//end class
