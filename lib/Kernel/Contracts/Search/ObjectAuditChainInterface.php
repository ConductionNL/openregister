<?php

/**
 * ObjectAuditChainInterface: the audit-trail chain check over the rows of a set of objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * Verifies the hash chain from the first to the last audit-trail row of the given objects,
 * so the report engine can show the result without reaching the audit services, which sit in a higher area.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
interface ObjectAuditChainInterface {
	/**
	 * What the check says when no audit-trail row was in scope.
	 *
	 * @var string
	 */
	public const NOTHING_VERIFIED = 'No audit-trail entries were verified: no object in scope has any.';

	/**
	 * The chain check over the objects' audit-trail rows; nothing is verified when they have none.
	 *
	 * @param list<string> $objectUuids The objects.
	 *
	 * @return array{valid: bool|null, entriesVerified: int, brokenAt: mixed, range: array{from: int, to: int}|null, note?: string}
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function verify(array $objectUuids): array;
}//end interface
