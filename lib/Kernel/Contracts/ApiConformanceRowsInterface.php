<?php

/**
 * The rule rows of the judged API documents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The port through which the report engine reads the NL GOV rule results, so Search does not depend on the Oas area.
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */
interface ApiConformanceRowsInterface {
	/**
	 * One row per rule: `id`, `title`, `level`, `result`, `findingCount`, `findings` (one `path: message` line each) and `registerId`.
	 *
	 * The rows are not filtered by the caller's read rights: the same documents are public on the conformance routes.
	 * Without a register the combined document of every register is judged.
	 *
	 * @param string|null $register The register (slug, uuid or id), or null for all registers.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public function rows(?string $register): array;
}//end interface
