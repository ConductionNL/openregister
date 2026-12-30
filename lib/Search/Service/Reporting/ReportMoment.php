<?php

/**
 * OpenRegister ReportMoment
 *
 * A report date value as a moment.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * A report date value as a moment.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * Woo compliance report (listed in phpmd.xml StaticAccess). Split out of
 * ReportDateDifference, which reads rows and whose moment() delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class ReportMoment {

	/**
	 * The current moment.
	 *
	 * @return DateTimeInterface
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public static function now(): DateTimeInterface {
		return new DateTimeImmutable('now');
	}//end now()

	/**
	 * A date value as a moment, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeInterface|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function of(mixed $value): DateTimeInterface|null {
		if ($value instanceof DateTimeInterface) {
			return $value;
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return null;
		}
	}//end of()
}//end class
