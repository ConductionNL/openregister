<?php

/**
 * The checks a metric or histogram section must pass before a report reads anything.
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
 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Refuses a malformed metric or histogram section, so a typo is a 400 rather than half a report.
 *
 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
 */
final class ReportSectionShape {
	/**
	 * Refuse a metric section whose expression or thresholds do not parse, and a histogram
	 * section that cannot be counted. Sections of other types pass.
	 *
	 * @param array<string, mixed> $section The section, of a known type.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section is malformed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricLevel::thresholds() is a stateless validator over its argument; there is nothing to inject.
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function assert(array $section): void {
		$type = (string)($section['type'] ?? 'grouped');
		if ($type === 'metric') {
			new ReportMetricExpression(expression: (string)($section['expression'] ?? ''));
			ReportMetricLevel::thresholds(thresholds: ($section['thresholds'] ?? []));
		}

		if ($type === 'histogram') {
			(new ReportDistribution())->assertHistogram(section: $section);
		}
	}//end assert()
}//end class
