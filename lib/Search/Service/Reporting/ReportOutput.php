<?php

/**
 * What a report run produces: the written report and, when the template asks, a stored result.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Writes a resolved report in its format and keeps the run's figures when the
 * template names a `result` schema (ReportResultStore).
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportOutput {
	/**
	 * Constructor.
	 *
	 * @param ReportRenderService    $renderService Writes the report in the chosen format.
	 * @param ReportResultStore|null $results       Keeps a run's figures; null stores nothing.
	 */
	public function __construct(
		private readonly ReportRenderService $renderService,
		private readonly ?ReportResultStore $results = null,
	) {
	}//end __construct()

	/**
	 * Refuse a template whose `result` block cannot be honoured, before anything is read.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When `result` names no schema.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function check(array $template): void {
		$this->results?->target(template: $template);
	}//end check()

	/**
	 * Store the run's result when the template asks for it, then write the report.
	 *
	 * @param ReportContent                                                         $content The resolved report.
	 * @param array{template: array<string, mixed>, period: ReportPeriod, format: string} $run     The template, period and format of the run.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function write(ReportContent $content, array $run): array {
		$this->results?->store(run: $run, resolved: $content->resolvedWidgets);

		return $this->renderService->renderContent(content: $content, format: $run['format']);
	}//end write()
}//end class
