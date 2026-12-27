<?php

/**
 * ConnectionHealthReportInterface: runs the connection-health kind of a scheduled report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use DateTimeImmutable;

/**
 * Runs the daily connection-health report.
 *
 * Configuration's scheduled reports run this kind; Integrations builds the report
 * from integriq's connection registry and binds this port in its own map.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */
interface ConnectionHealthReportInterface {

	/**
	 * Run the report: the CSV with its row count, and what the mail says.
	 *
	 * @param array<string, mixed> $options The stored options.
	 * @param DateTimeImmutable    $now     The end of the lookback.
	 *
	 * @return array{bytes: string, rowCount: int, attention: int, subject: string, lines: array<int, string>, quiet: bool} The run.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
	 */
	public function run(array $options, DateTimeImmutable $now): array;
}//end interface
