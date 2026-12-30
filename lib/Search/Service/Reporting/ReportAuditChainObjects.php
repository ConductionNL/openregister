<?php

/**
 * The objects an audit-chain report section covers, for a caller who may read the audit trail.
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
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Reads the uuids of a section's objects in the period with the caller's rights, after refusing a caller who may not read the audit trail.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class ReportAuditChainObjects {
	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $rows Reads the section's objects with the caller's rights.
	 * @param ReportAuditUser $reader The signed-in user, when that user may read the audit trail.
	 */
	public function __construct(
		private readonly ReportRowReader $rows,
		private readonly ReportAuditUser $reader,
	) {
	}//end __construct()

	/**
	 * The uuids of the section's objects in the period.
	 *
	 * @param ReportSectionSource $source Where the section reads.
	 * @param ReportPeriod $period The period.
	 *
	 * @return list<string>
	 *
	 * @throws NotAuthorizedException When the caller may not read the audit trail or the schema.
	 * @throws \InvalidArgumentException When too many objects match.
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function uuids(ReportSectionSource $source, ReportPeriod $period): array {
		$this->reader->assertMayRead();
		[$register, $schema] = $this->rows->pair(registerRef: $source->register, schemaRef: $source->schema);
		$filter = $period->narrow(filter: $source->filter, field: $source->dateField, cumulative: $source->cumulative);
		$uuids = [];
		foreach ($this->rows->rows(register: $register, schema: $schema, filter: $filter, fields: []) as $row) {
			$uuids[] = (string)($row['@self']['id'] ?? $row['id'] ?? '');
		}

		return array_values(array_filter($uuids, static fn (string $uuid): bool => $uuid !== ''));
	}//end uuids()
}//end class
