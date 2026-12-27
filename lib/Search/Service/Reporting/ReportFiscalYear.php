<?php

/**
 * A fiscal year that starts on the first of a chosen month.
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
 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Turns a fiscal year number into its period.
 *
 * A fiscal year starting in January is the calendar year. One starting in
 * July is named after the year it ends in: fiscal 2026 runs from 1 July 2025
 * up to and including 30 June 2026.
 */
final class ReportFiscalYear {
	/**
	 * The month the fiscal year starts in, 1 to 12.
	 *
	 * @var int
	 */
	private readonly int $startMonth;

	/**
	 * A fiscal year starting on the first of `$startMonth`.
	 *
	 * @param int $startMonth The month it starts in, 1 to 12.
	 *
	 * @throws InvalidArgumentException When the month is not 1 to 12.
	 *
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function __construct(int $startMonth) {
		if ($startMonth < 1 || $startMonth > 12) {
			throw new InvalidArgumentException('`fiscalYearStart` MUST be a month from 1 to 12');
		}

		$this->startMonth = $startMonth;
	}//end __construct()

	/**
	 * The fiscal year that ends in `$year`.
	 *
	 * @param int $year The year the fiscal year ends in.
	 *
	 * @return ReportPeriod Both bounds inclusive.
	 *
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function period(int $year): ReportPeriod {
		$startYear = $year;
		if ($this->startMonth > 1) {
			$startYear = ($year - 1);
		}

		$start = new DateTimeImmutable(sprintf('%04d-%02d-01', $startYear, $this->startMonth));

		return new ReportPeriod(from: $start->format('Y-m-d'), to: $start->modify('+1 year -1 day')->format('Y-m-d'));
	}//end period()
}//end class
