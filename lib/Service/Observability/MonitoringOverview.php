<?php

/**
 * The figures of the Monitoring tab on the OpenRegister admin page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\AppHost\Observability\MetricsAccessGuard;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Collects what the Monitoring tab shows: the last judged request window with the
 * alert thresholds and their outcome, the object, register and schema totals, and
 * how the Prometheus endpoint is reached.
 *
 * Health is not repeated here: the tab reads `/api/health` itself, so it shows exactly
 * what an outside monitor sees. The metrics token is never returned, only whether one
 * is set. A figure that cannot be read is null and logged, never thrown.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
class MonitoringOverview {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db        Counts registers and schemas.
	 * @param ObjectCountMetricsProvider $objects   Counts the live objects.
	 * @param RequestAlertEvaluator      $alerts    Holds the last judged window, thresholds and outcomes.
	 * @param IAppConfig                 $appConfig Holds the metrics access settings.
	 * @param LoggerInterface            $logger    Logs a figure that cannot be read.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ObjectCountMetricsProvider $objects,
		private readonly RequestAlertEvaluator $alerts,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The figures of the Monitoring tab.
	 *
	 * @return array{
	 *     window: array{minutes: int, requests: int, errors: int, averageMs: int|null}|null,
	 *     alerts: array{errorRate: array{threshold: int|null, exceeded: bool}, responseTime: array{threshold: int|null, exceeded: bool}},
	 *     totals: array{objects: int|null, registers: int|null, schemas: int|null},
	 *     metrics: array{tokenSet: bool, allowedRanges: int}
	 * }
	 *
	 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function summary(): array {
		return [
			'window' => $this->window(),
			'alerts' => $this->alertState(),
			'totals' => [
				'objects' => $this->objectTotal(),
				'registers' => $this->rowCount(table: 'openregister_registers'),
				'schemas' => $this->rowCount(table: 'openregister_schemas'),
			],
			'metrics' => [
				'tokenSet' => $this->configValue(key: MetricsAccessGuard::CONFIG_TOKEN) !== '',
				'allowedRanges' => count(
					array_filter(
						array_map('trim', explode(',', $this->configValue(key: MetricsAccessGuard::CONFIG_ALLOWED_IPS))),
						static fn (string $entry): bool => $entry !== ''
					)
				),
			],
		];
	}//end summary()

	/**
	 * The last judged request window, or null before there is one or when it cannot be read.
	 *
	 * @return array{minutes: int, requests: int, errors: int, averageMs: int|null}|null
	 */
	private function window(): ?array {
		try {
			return $this->alerts->lastWindow();
		} catch (Throwable $e) {
			$this->logger->warning('[MonitoringOverview] the request window could not be read: '.$e->getMessage());
			return null;
		}
	}//end window()

	/**
	 * Each threshold with whether the last window crossed it.
	 *
	 * @return array{errorRate: array{threshold: int|null, exceeded: bool}, responseTime: array{threshold: int|null, exceeded: bool}}
	 */
	private function alertState(): array {
		$thresholds = ['errorRatePercent' => null, 'responseTimeP95Ms' => null];
		$outcomes   = ['errorRateExceeded' => false, 'responseTimeExceeded' => false];
		try {
			$thresholds = $this->alerts->thresholds();
			$outcomes   = $this->alerts->outcomes();
		} catch (Throwable $e) {
			$this->logger->warning('[MonitoringOverview] the alert state could not be read: '.$e->getMessage());
		}

		return [
			'errorRate' => ['threshold' => $thresholds['errorRatePercent'], 'exceeded' => $outcomes['errorRateExceeded']],
			'responseTime' => ['threshold' => $thresholds['responseTimeP95Ms'], 'exceeded' => $outcomes['responseTimeExceeded']],
		];
	}//end alertState()

	/**
	 * The live objects over every register and schema, or null when they cannot be counted.
	 *
	 * @return int|null
	 */
	private function objectTotal(): ?int {
		try {
			$families = $this->objects->metrics();
		} catch (Throwable $e) {
			$this->logger->warning('[MonitoringOverview] objects could not be counted: '.$e->getMessage());
			return null;
		}

		$samples = array_merge(...array_map(static fn (MetricSample $family): array => $family->samples, $families));
		return array_sum(array_map(static fn (array $sample): int => (int) $sample['value'], $samples));
	}//end objectTotal()

	/**
	 * The row count of a table, or null when it cannot be counted.
	 *
	 * @param string $table The table.
	 *
	 * @return int|null
	 */
	private function rowCount(string $table): ?int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select($qb->func()->count('*', 'cnt'))->from($table);
			$result = $qb->executeQuery();
			$count  = (int) $result->fetchOne();
			$result->closeCursor();
		} catch (Throwable $e) {
			$this->logger->warning('[MonitoringOverview] '.$table.' could not be counted: '.$e->getMessage());
			return null;
		}

		return $count;
	}//end rowCount()

	/**
	 * An app config value, '' when it is unset or cannot be read.
	 *
	 * @param string $key The config key.
	 *
	 * @return string
	 */
	private function configValue(string $key): string {
		try {
			return trim($this->appConfig->getValueString(AppIdentity::APP_ID, $key, ''));
		} catch (Throwable $unreadable) {
			unset($unreadable);
			return '';
		}
	}//end configValue()
}//end class
