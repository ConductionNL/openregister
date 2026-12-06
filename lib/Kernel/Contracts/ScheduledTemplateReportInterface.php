<?php
/**
 * ScheduledTemplateReportInterface: the report-template kind of a scheduled report, as the scheduler needs it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Validates a report-template report's options and renders it over the period that just ended.
 *
 * Implemented by \OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport; the
 * scheduled report service (Configuration) reaches it only through this contract (ADR-013 Rule 1).
 */
interface ScheduledTemplateReportInterface {

	/**
	 * Validate and normalise the options of a report-template report.
	 *
	 * @param mixed $options The submitted options.
	 *
	 * @return array{templateId: string, period: string, format: string} The options.
	 *
	 * @throws InvalidArgumentException When they are not valid.
	 */
	public function normaliseOptions(mixed $options): array;

	/**
	 * Render the report over the period its options name, relative to $now.
	 *
	 * @param array<string, mixed> $options The stored options.
	 * @param DateTimeImmutable    $now     The run's moment.
	 *
	 * @return array{bytes: string, rowCount: int, extension: string} The file and its extension.
	 *
	 * @throws InvalidArgumentException When the options or the template are not valid.
	 */
	public function run(array $options, DateTimeImmutable $now): array;
}//end interface
