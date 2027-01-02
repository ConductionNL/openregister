<?php

/**
 * The report engine's data source for a `hardeningControls` template.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Lists or counts the instance's hardening controls for one report section.
 *
 * The engine lives in Search and the controls in Compliance, which ranks above
 * it, so the engine names only this interface; the Compliance bindings supply
 * the implementation.
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */
interface ReportHardeningControlsSource {
	/**
	 * A section's data: the control rows, or the number of controls that pass the filters.
	 *
	 * @param ReportSectionRun $run The section and its filters; the period is ignored.
	 *
	 * @return array<string, mixed> `{groups: [], table: {columns, rows}}` for a rows section, `{groups: [{key, value}]}`
	 *                              for a total section.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the reader is not an administrator.
	 * @throws \InvalidArgumentException When the section type or a filter field is not one the controls have.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function data(ReportSectionRun $run): array;
}//end interface
