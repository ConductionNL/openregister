<?php

/**
 * Where one report section counts: its source, the filter narrowed to the period
 * and the sections already rendered that a calculated metric may name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * The source, period filter and rendered sections one section is counted against.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionScope {
	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource                             $source Where the section counts.
	 * @param array<string, mixed>                            $filter The source filter, narrowed to the period.
	 * @param array<string, array{within: int, groups: int}> $sets   The rendered sections a calculated metric may name, by key.
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly array $filter,
		public readonly array $sets=[],
	) {
	}//end __construct()

	/**
	 * The period filter with an aggregation's own condition on top.
	 *
	 * @param array<string, mixed> $extra The condition; its keys win over the period filter.
	 *
	 * @return array<string, mixed> The combined filter.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function filterWith(array $extra): array {
		return array_merge($this->filter, $extra);
	}//end filterWith()

	/**
	 * A rendered section's WITHIN or GROUPS count.
	 *
	 * @param string $key    The section key.
	 * @param string $metric WITHIN or GROUPS.
	 *
	 * @return int|null The count, or null when no such section was rendered.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function setCount(string $key, string $metric): ?int {
		return ($this->sets[$key][$metric] ?? null);
	}//end setCount()

	/**
	 * The DATEDIFF or SUMPRODUCT of a calculated metric over this scope, with the caller's rights.
	 *
	 * @param ReportObjectMetrics|null $reader The per-object reader; without it both are refused.
	 * @param string                   $metric DATEDIFF or SUMPRODUCT.
	 * @param array<string, mixed>     $args   The metric's arguments: the two date fields and the unit, or the factors.
	 *
	 * @return float|null The value, or null when no object has what it needs.
	 *
	 * @throws InvalidArgumentException When no per-object reader is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function objectMetric(?ReportObjectMetrics $reader, string $metric, array $args): ?float {
		if ($reader === null) {
			throw new InvalidArgumentException(strtoupper($metric).' is not available here');
		}

		return $reader->answer(source: $this->source, call: ['metric' => $metric, 'filter' => $this->filter, 'args' => $args]);
	}//end objectMetric()
}//end class
