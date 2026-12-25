<?php

/**
 * OpenRegister ReportValuePair
 *
 * The two values a report condition compares.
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

/**
 * The left and right value of one comparison, and whether they compare as calendar days.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportValuePair {

	/**
	 * The left value.
	 *
	 * @var mixed
	 */
	public readonly mixed $left;

	/**
	 * The right value.
	 *
	 * @var mixed
	 */
	public readonly mixed $right;

	/**
	 * Constructor.
	 *
	 * @param array{0: mixed, 1: mixed} $values The left and the right value.
	 * @param boolean                   $byDay  Whether to compare calendar days (a side is `TODAY`).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: the flag is a named readonly field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(array $values, public readonly bool $byDay=false) {
		[$this->left, $this->right] = $values;
	}//end __construct()
}//end class
