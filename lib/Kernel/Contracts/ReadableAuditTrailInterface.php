<?php
/**
 * ReadableAuditTrailInterface: the audit trail entries one user may read, for a higher area to count.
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
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Walks the audit trail as far as one user may read it.
 *
 * Compliance keeps the trail and answers this contract with the same scope
 * its scoped audit list applies: only entries whose object the user may
 * read, with the properties the user may not see removed.
 */
interface ReadableAuditTrailInterface {

	/**
	 * Every readable entry that matches the column filters, newest first.
	 *
	 * The entries are read page by page while the caller iterates, so a long
	 * trail is never held in memory at once.
	 *
	 * @param string               $userId  The user whose rights decide what is readable.
	 * @param array<string, mixed> $filters Column filters (`register`, `schema`, `action`, `user`,
	 *                                      and `created` as `['gte' => ..., 'lt' => ...]`).
	 *
	 * @return iterable<array<string, mixed>> Each entry as the scoped list shows it.
	 *
	 * @throws \LengthException While iterating, when the walk is longer than the trail allows one caller; narrow the filters.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function readable(string $userId, array $filters): iterable;
}//end interface
