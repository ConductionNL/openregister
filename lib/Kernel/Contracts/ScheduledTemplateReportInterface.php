<?php
/**
 * ScheduledTemplateReportInterface: what a scheduled report needs of the report-template kind.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Validates the options of a report-template report and runs one.
 *
 * Implemented by \OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport, so the
 * scheduled-report service (Configuration) reaches the Search component through this contract.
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
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public function validOptions(mixed $options): array;

	/**
	 * Render the template over the period its options name.
	 *
	 * @param array<string, mixed> $options The stored options.
	 * @param DateTimeImmutable    $now     The run's moment.
	 *
	 * @return array{bytes: string, rowCount: int, extension: string} The file and its extension.
	 *
	 * @throws InvalidArgumentException When the options or the template are not valid.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-scheduled-report-generation
	 */
	public function run(array $options, DateTimeImmutable $now): array;
}//end interface
