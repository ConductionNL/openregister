<?php

/**
 * Server-side data for report widgets in `statistics` mode
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\DashboardAuditReads;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Answers a `statistics`-mode widget in a server-side render (xlsx, pdf, a
 * scheduled report) with the same read the live dashboard endpoint makes
 * (openregister#1372). The audit-trail reads are for administrators and the
 * auditor group, as on `/api/dashboard/...`: anyone else, and a scheduled
 * report whose owner is neither, gets null, which renders as "No data
 * available". One read per endpoint, register, schema and window per render.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-statistics-widgets-render-server-side-req-rbe-stat-001
 */
class ReportStatisticsResolver {
	/**
	 * The endpoints a `statistics` data source may name.
	 *
	 * @var list<string>
	 */
	public const ENDPOINTS = ['audit-trail/statistics', 'audit-trail/action-chart-data', 'audit-trail/action-distribution'];

	/**
	 * Reads already made in this request, by key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $memo = [];

	/**
	 * Constructor.
	 *
	 * @param DashboardAuditReads        $auditReads   The dashboard's audit-trail reads.
	 * @param IUserSession               $userSession  Whose render this is.
	 * @param IGroupManager              $groupManager Tells an administrator.
	 * @param AuditorGroupInterface|null $auditors     The auditor group an administrator named, if any.
	 */
	public function __construct(
		private readonly DashboardAuditReads $auditReads,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ?AuditorGroupInterface $auditors = null,
	) {
	}//end __construct()

	/**
	 * The data of a `statistics` data source, or null when the endpoint is unknown or the reader may not see it.
	 *
	 * @param array<string, mixed> $dataSource The widget's data source: `endpoint`, optional `register`, `schema`, `hours`.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-statistics-widgets-render-server-side-req-rbe-stat-001
	 */
	public function resolve(array $dataSource): ?array {
		$endpoint = (string)($dataSource['endpoint'] ?? '');
		if (in_array($endpoint, self::ENDPOINTS, true) === false || $this->mayRead() === false) {
			return null;
		}

		$ids = array_map(static fn (string $part): string => (string)self::idOrNull(value: ($dataSource[$part] ?? null)), ['register', 'schema', 'hours']);
		$key = implode(':', [$endpoint, ...$ids]);

		return $this->memo[$key] ??= $this->read(endpoint: $endpoint, dataSource: $dataSource);
	}//end resolve()

	/**
	 * Make the read an endpoint stands for.
	 *
	 * @param string               $endpoint   One of ENDPOINTS.
	 * @param array<string, mixed> $dataSource The widget's data source: optional `register`, `schema` and `hours` (null for all time).
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $endpoint, array $dataSource): array {
		$scope = new DashboardScope(
			registerId: self::idOrNull(value: ($dataSource['register'] ?? null)),
			schemaId: self::idOrNull(value: ($dataSource['schema'] ?? null))
		);
		$hours = self::idOrNull(value: ($dataSource['hours'] ?? null));

		return match ($endpoint) {
			'audit-trail/statistics' => $this->auditReads->getAuditTrailStatistics(scope: $scope, hours: $hours),
			'audit-trail/action-chart-data' => $this->auditReads->getAuditTrailActionChartData(period: $scope->during(from: null, till: null)),
			default => $this->auditReads->getAuditTrailActionDistribution(scope: $scope, hours: $hours),
		};
	}//end read()

	/**
	 * Whether the render's user may read the audit trail: an administrator or a member of the auditor group.
	 *
	 * @return bool
	 */
	private function mayRead(): bool {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return false;
		}

		return $this->groupManager->isAdmin($uid) === true || $this->auditors?->admits($uid) === true;
	}//end mayRead()

	/**
	 * A positive integer id from a data-source value, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 */
	private static function idOrNull(mixed $value): int|null {
		if (is_int($value) === true || (is_string($value) === true && ctype_digit($value) === true)) {
			$id = (int)$value;
			if ($id > 0) {
				return $id;
			}
		}

		return null;
	}//end idOrNull()
}//end class
