<?php

/**
 * Answers the report engine's conformance port from the NL GOV conformance service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use Override;
use OCA\OpenRegister\Kernel\Contracts\ApiConformanceRowsInterface;

/**
 * Judges the document of one register, or the combined one, and hands the rule results over as rows.
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */
class NlGovConformanceRows implements ApiConformanceRowsInterface {
	/**
	 * Constructor.
	 *
	 * @param NlGovConformanceService $conformance Generates and judges the document.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(private readonly NlGovConformanceService $conformance) {
	}//end __construct()

	/**
	 * One row per rule of the judged document.
	 *
	 * @param string|null $register The register, or null for the combined document.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ApiConformanceRows::fromReport is a pure mapping of a report to rows.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	#[Override]
	public function rows(?string $register): array {
		return ApiConformanceRows::fromReport(report: $this->conformance->report(registerId: $register), registerId: $register);
	}//end rows()
}//end class
