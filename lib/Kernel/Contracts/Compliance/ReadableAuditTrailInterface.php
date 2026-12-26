<?php
/**
 * ReadableAuditTrailInterface: the audit trail entries one user may read, for a higher area to count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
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

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

/**
 * Walks the audit trail as far as one user may read it.
 *
 * Compliance keeps the trail and answers this contract with the same scope
 * its scoped audit list applies: only entries whose object the user may
 * read, with the properties the user may not see removed.
 */
interface ReadableAuditTrailInterface {

	/**
	 * Hand every readable entry that matches the column filters to a visitor, newest first.
	 *
	 * @param string                                $userId  The user whose rights decide what is readable.
	 * @param array<string, mixed>                  $filters Column filters (`register`, `schema`, `action`, `user`,
	 *                                                       and `created` as `['gte' => ..., 'lt' => ...]`).
	 * @param callable(array<string, mixed>): void $visit   Called once per readable entry, with the entry as the scoped list shows it.
	 *
	 * @return int How many entries were handed to the visitor.
	 *
	 * @throws \LengthException When the walk is longer than the trail allows one caller; narrow the filters.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function eachReadable(string $userId, array $filters, callable $visit): int;
}//end interface
