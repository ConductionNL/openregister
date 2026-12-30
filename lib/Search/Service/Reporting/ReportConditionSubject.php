<?php

/**
 * OpenRegister ReportConditionSubject
 *
 * The object and render date a report condition is evaluated against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One object of the data source, the render date and the report period, as a condition reads them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportConditionSubject {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $row   The object, as the row reader gives it.
	 * @param DateTimeImmutable    $today  The render date; `TODAY` is its calendar day.
	 * @param ReportPeriod|null    $period The report period; `PERIOD_START` and `PERIOD_END` are its first and last day.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		public readonly array $row,
		public readonly DateTimeImmutable $today,
		public readonly ?ReportPeriod $period=null
	) {
	}//end __construct()

	/**
	 * The value of an operand for this object: a field, a literal, `TODAY` or a period bound.
	 *
	 * @param array<string, mixed> $operand The parsed operand.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields is a stateless reader.
	 */
	public function valueOf(array $operand): mixed {
		if (array_key_exists('field', $operand) === true) {
			return ReportRowFields::valueOf(row: $this->row, field: $operand['field']);
		}

		if (array_key_exists('value', $operand) === true) {
			return $operand['value'];
		}

		if (array_key_exists('parameter', $operand) === true) {
			throw new InvalidArgumentException('The condition reads `$'.$operand['parameter'].'`, which has no value');
		}

		return $this->named(operand: $operand);
	}//end valueOf()

	/**
	 * The value of `TODAY`, `PERIOD_START` or `PERIOD_END`; a period bound is null without a period.
	 *
	 * @param array<string, mixed> $operand `{today: true}` or `{period: 'from'|'to'}`.
	 *
	 * @return DateTimeImmutable|string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function named(array $operand): DateTimeImmutable|string|null {
		if (array_key_exists('now', $operand) === true) {
			return $this->today->modify(sprintf('%+d hours', $operand['now']));
		}

		if (array_key_exists('today', $operand) === true) {
			return $this->today;
		}

		if ($operand['period'] === 'from') {
			return $this->period?->from;
		}

		return $this->period?->to;
	}//end named()
}//end class
