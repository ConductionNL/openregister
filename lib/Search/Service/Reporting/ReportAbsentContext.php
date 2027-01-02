<?php

/**
 * OpenRegister ReportAbsentContext
 *
 * What a `NOT EXISTS` test needs to read its related objects.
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
 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;

/**
 * The row reader, register, render date and reader a `NOT EXISTS` test reads with.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
 */
final class ReportAbsentContext {

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader   $rows     Reads the related objects with the caller's rights.
	 * @param Register          $register The register of the section.
	 * @param DateTimeImmutable $today    The render date.
	 * @param string|null       $reader   The Nextcloud user id `ME` stands for; null without a signed-in user.
	 */
	public function __construct(
		public readonly ReportRowReader $rows,
		public readonly Register $register,
		public readonly DateTimeImmutable $today,
		public readonly ?string $reader,
	) {
	}//end __construct()
}//end class
