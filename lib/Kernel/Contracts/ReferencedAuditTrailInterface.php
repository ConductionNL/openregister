<?php

/**
 * Walks the audit trail without the scope of each entry's own object.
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
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Walks the audit trail by column filters only, for a caller that applies its own readability rule.
 *
 * Unlike {@see ReadableAuditTrailInterface} nothing here checks who may read the object an entry
 * hangs on: the caller MUST keep only entries the reader may see (the report reference scope keeps
 * the entries whose referenced object the reader may read) and MUST NOT show the entries themselves.
 */
interface ReferencedAuditTrailInterface {

	/**
	 * Every entry that matches the column filters, newest first, without its session, request and address.
	 *
	 * @param array<string, mixed> $filters Column filters, as {@see ReadableAuditTrailInterface::readable()} takes them.
	 *
	 * @return iterable<array<string, mixed>> Each entry with its decoded `changed` payload.
	 *
	 * @throws \LengthException While iterating, when the walk is longer than the trail allows one caller; narrow the filters.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function referenced(array $filters): iterable;
}//end interface
