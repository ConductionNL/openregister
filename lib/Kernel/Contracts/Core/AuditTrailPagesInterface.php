<?php

/**
 * AuditTrailPagesInterface: one role of AuditRecorderInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Read the audit trail as plain arrays: one object's history, or one page of the whole trail.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface}, which extends it.
 */
interface AuditTrailPagesInterface {

	/**
	 * Every audit entry of one object, oldest first, each as its serialised fields.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function historyOf(string $objectUuid): array;

	/**
	 * One page of the audit trail, each entry as its serialised fields.
	 *
	 * @param ListQuery $query The limit, offset, filters, sort and search.
	 *
	 * @return list<array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function trailOf(ListQuery $query): array;
}//end interface
