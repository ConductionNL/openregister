<?php

/**
 * The figures of the OpenRegister operations widget.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Dashboard
 * @package  OCA\OpenRegister\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Dashboard;

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider;
use OCA\OpenRegister\Service\Observability\RequestAlertEvaluator;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the figures the operations widget shows. A figure that cannot be read is logged
 * and comes back as null, so the widget leaves it out.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
class OperationsFigures {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db      Counts registers and schemas.
	 * @param ObjectCountMetricsProvider $objects Counts the live objects.
	 * @param RequestAlertEvaluator      $windows Holds the last judged request window.
	 * @param LoggerInterface            $logger  Logs a figure that cannot be read.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ObjectCountMetricsProvider $objects,
		private readonly RequestAlertEvaluator $windows,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The live objects over every register and schema, or null when they cannot be counted.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function objectTotal(): ?int {
		try {
			$families = $this->objects->metrics();
		} catch (Throwable $e) {
			$this->logger->warning('[OperationsDashboardWidget] objects could not be counted: '.$e->getMessage());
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
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function rowCount(string $table): ?int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select($qb->func()->count('*', 'cnt'))->from($table);
			$result = $qb->executeQuery();
			$count  = (int) $result->fetchOne();
			$result->closeCursor();
		} catch (Throwable $e) {
			$this->logger->warning('[OperationsDashboardWidget] '.$table.' could not be counted: '.$e->getMessage());
			return null;
		}

		return $count;
	}//end rowCount()

	/**
	 * The last judged request window, or null before there is one or when it cannot be read.
	 *
	 * @return array{minutes: int, requests: int, errors: int, averageMs: int|null}|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function lastWindow(): ?array {
		try {
			return $this->windows->lastWindow();
		} catch (Throwable $e) {
			$this->logger->warning('[OperationsDashboardWidget] the request window could not be read: '.$e->getMessage());
			return null;
		}
	}//end lastWindow()
}//end class
