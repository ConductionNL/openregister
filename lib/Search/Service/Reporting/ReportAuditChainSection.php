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

use OCA\OpenRegister\Db\AuditTrailIdRange;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Resolves the objects of a section with the caller's rights, finds the id range of their
 * audit-trail rows and verifies the chain over that range. It computes no hash of its own.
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
	public const NOTHING_VERIFIED = 'No audit-trail entries were verified: no object in scope has any.';

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader           $rows        Reads the section's objects with the caller's rights.
	 * @param AuditTrailIdRange         $range       Finds the id range of the objects' audit-trail rows.
	 * @param AuditHashServiceInterface $chain       Verifies the hash chain.
	 * @param IUserSession              $userSession The signed-in user.
	 * @param IGroupManager             $groups      Says whether the user is an administrator.
	 * @param AuditorGroupInterface|null $auditors   Says whether the user is an auditor; without it only administrators read the trail.
	 */
	public function __construct(
		private readonly ReportRowReader $rows,
		private readonly AuditTrailIdRange $range,
		private readonly AuditHashServiceInterface $chain,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groups,
		private readonly ?AuditorGroupInterface $auditors = null,
	) {
	}//end __construct()

	/**
	 * The chain check over the section's objects in the period.
	 *
	 * @param ReportSectionSource $source Where the section reads.
	 * @param ReportPeriod        $period The period.
	 *
	 * @return array{auditChain: array<string, mixed>, table: array{columns: list<string>, rows: list<list<string>>}}
	 *
	 * @throws NotAuthorizedException When the caller may not read the audit trail or the schema.
	 * @throws \InvalidArgumentException When too many objects match.
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function data(ReportSectionSource $source, ReportPeriod $period): array {
		$this->assertMayReadTrail();
		$range = $this->range->of(objectUuids: $this->objectUuids(source: $source, period: $period));
		if ($range === null) {
			return self::shaped(check: ['valid' => null, 'entriesVerified' => 0, 'brokenAt' => null, 'range' => null, 'note' => self::NOTHING_VERIFIED]);
		}

		$result = $this->chain->verifyChain(from: $range['from'], to: $range['to']);

		return self::shaped(
			check: [
				'valid' => ($result['valid'] ?? false) === true,
				'entriesVerified' => (int)($result['entriesVerified'] ?? 0),
				'brokenAt' => $result['brokenAt'] ?? null,
				'range' => $range,
			]
		);
	}//end data()

	/**
	 * Refuse a caller who may not read the audit trail: only administrators and auditors may.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller is anonymous or neither administrator nor auditor.
	 */
	private function assertMayReadTrail(): void {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid !== null && ($this->groups->isAdmin($uid) === true || $this->auditors?->admits(uid: $uid) === true)) {
			return;
		}

		throw new NotAuthorizedException(message: 'You may not read the audit trail this report section verifies.');
	}//end assertMayReadTrail()

	/**
	 * The uuids of the section's objects in the period, read with the caller's rights.
	 *
	 * @param ReportSectionSource $source Where the section reads.
	 * @param ReportPeriod        $period The period.
	 *
	 * @return list<string>
	 */
	private function objectUuids(ReportSectionSource $source, ReportPeriod $period): array {
		[$register, $schema] = $this->rows->pair(registerRef: $source->register, schemaRef: $source->schema);
		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);
		$uuids  = [];
		foreach ($this->rows->rows(register: $register, schema: $schema, filter: $filter, fields: []) as $row) {
			$uuid = (string)($row['@self']['id'] ?? $row['id'] ?? '');
			if ($uuid !== '') {
				$uuids[] = $uuid;
			}
		}

		return $uuids;
	}//end objectUuids()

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
