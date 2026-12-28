<?php

/**
 * A report section that verifies the audit-trail hash chain of the objects it covers.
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
use OCA\OpenRegister\Kernel\Contracts\Search\ObjectAuditChainInterface;

/**
 * Finds the id range of the audit-trail rows of a section's objects and verifies the chain over that range. It computes no hash of its own.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class ReportAuditChainSection {
	/**
	 * The section type this class renders.
	 *
	 * @var string
	 */
	public const TYPE = 'audit-chain';

	/**
	 * What the section says when no audit-trail row was in scope.
	 *
	 * @var string
	 */
	public const NOTHING_VERIFIED = ObjectAuditChainInterface::NOTHING_VERIFIED;

	/**
	 * Constructor.
	 *
	 * @param ReportAuditChainObjects $objects The section's objects, for a caller who may read the audit trail.
	 * @param ObjectAuditChainInterface $check Verifies the chain over the objects' audit-trail rows.
	 */
	public function __construct(
		private readonly ReportAuditChainObjects $objects,
		private readonly ObjectAuditChainInterface $check,
	) {
	}//end __construct()

	/**
	 * The chain check over the section's objects in the period.
	 *
	 * @param ReportSectionSource $source Where the section reads.
	 * @param ReportPeriod $period The period.
	 *
	 * @return array{auditChain: array<string, mixed>, table: array{columns: list<string>, rows: list<list<string>>}}
	 *
	 * @throws NotAuthorizedException When the caller may not read the audit trail or the schema.
	 * @throws \InvalidArgumentException When too many objects match.
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function data(ReportSectionSource $source, ReportPeriod $period): array {
		return self::shaped(check: $this->check->verify(objectUuids: $this->objects->uuids(source: $source, period: $period)));
	}//end data()

	/**
	 * The check as the writers read it: the result itself, and a two-column table of it.
	 *
	 * @param array<string, mixed> $check The check's result.
	 *
	 * @return array{auditChain: array<string, mixed>, table: array{columns: list<string>, rows: list<list<string>>}}
	 */
	private static function shaped(array $check): array {
		$rows = [['Entries verified', (string)$check['entriesVerified']]];
		if ($check['range'] === null) {
			$rows[] = ['Result', self::NOTHING_VERIFIED];
			return ['auditChain' => $check, 'table' => ['columns' => ['Check', 'Result'], 'rows' => $rows]];
		}

		$intact = 'no';
		if ($check['valid'] === true) {
			$intact = 'yes';
		}

		array_unshift($rows, ['Chain intact', $intact]);
		$rows[] = ['Broken at entry', (string)($check['brokenAt'] ?? 'none')];
		$rows[] = ['Entries', sprintf('%d to %d', $check['range']['from'], $check['range']['to'])];

		return ['auditChain' => $check, 'table' => ['columns' => ['Check', 'Result'], 'rows' => $rows]];
	}//end shaped()
}//end class
