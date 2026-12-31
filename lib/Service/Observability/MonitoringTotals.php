<?php

/**
 * The object, register and schema totals of the Monitoring tab, read as they are.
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
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCP\IDBConnection;

/**
 * Counts the live objects and the rows of a table. A count that cannot be read
 * throws; MonitoringOverview turns that into a null figure and a log line.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
class MonitoringTotals {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db      Counts registers and schemas.
	 * @param ObjectCountMetricsProvider $objects Counts the live objects.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ObjectCountMetricsProvider $objects,
	) {
	}//end __construct()

	/**
	 * The live objects over every register and schema.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function objects(): int {
		$samples = array_merge(...array_map(static fn (MetricSample $family): array => $family->samples, $this->objects->metrics()));
		return array_sum(array_map(static fn (array $sample): int => (int) $sample['value'], $samples));
	}//end objects()

	/**
	 * The row count of a table.
	 *
	 * @param string $table The table.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	public function rows(string $table): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from($table);
		$result = $qb->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end rows()
}//end class
