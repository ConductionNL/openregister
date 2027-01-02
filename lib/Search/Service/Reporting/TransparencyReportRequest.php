<?php

/**
 * TransparencyReportRequest — what a Woo report is asked about.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;

/**
 * The register, schema, year, field names and day a Woo report is drawn up for.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyReportRequest {
	/**
	 * The register's slug or id.
	 *
	 * @var string
	 */
	public readonly string $registerRef;

	/**
	 * The schema's slug or id; empty when the register has one schema.
	 *
	 * @var string
	 */
	public readonly string $schemaRef;

	/**
	 * Constructor.
	 *
	 * @param TransparencyReportTarget $target The register and schema.
	 * @param int                      $year   The year.
	 * @param TransparencyReportFields $fields The field names.
	 * @param DateTimeImmutable        $today  Today, for "published" and "overdue"; now when not given.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function __construct(
		TransparencyReportTarget $target,
		public readonly int $year,
		public readonly TransparencyReportFields $fields,
		public readonly DateTimeImmutable $today=new DateTimeImmutable('now'),
	) {
		$this->registerRef = $target->registerRef;
		$this->schemaRef   = $target->schemaRef;
	}//end __construct()
}//end class
