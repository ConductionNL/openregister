<?php

/**
 * TrailQueryInterface: The audit trail as a filtered, sorted list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The audit trail as a filtered, sorted list.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface TrailQueryInterface
{

	/**
	 * The columns findTrail() filters and sorts on. A key outside this list is dropped.
	 *
	 * Absent from this allowlist a filter is not rejected, it is silently DROPPED by the
	 * `continue` in findTrail(): `?flow_run=<uuid>` (flow attribution) or `?cause=import`
	 * (the cause and its run) would answer the WHOLE unfiltered trail with a 200 and read as a
	 * run or load that had touched everything on the instance. REQ-HSA-011: the list reads
	 * one `category` at a time; without it the administrative rows mix into the record history.
	 *
	 * @var string[]
	 */
	public const QUERY_COLUMNS = [
		'id', 'uuid', 'schema', 'register', 'object', 'object_uuid', 'action', 'changed', 'user', 'user_name',
		'session', 'request', 'ip_address', 'version', 'created', 'flow_run', 'flow_node', 'flow_step', 'cause',
		'cause_run', 'category',
	];

	/**
	 * Audit trails matching a listing's filters, search and sort, from its offset.
	 *
	 * An unbounded listing ({@see ListQuery::unbounded()}) returns every match.
	 *
	 * @param ListQuery $query The limit, offset, filters, sort and search.
	 *
	 * @return AuditTrail[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\AuditTrail>
	 */
	public function findTrail(ListQuery $query): array;

	/**
	 * The number of audit trails a listing's filters match (findTrail()'s filters; no search, sort or page).
	 *
	 * @param array $filters The filters, keyed by column.
	 *
	 * @return int The number of matching rows.
	 *
	 * @spec openspec/changes/archive/2026-12-05-audit-trail-list-counts-in-the-database/tasks.md#task-1.1
	 */
	public function countTrail(array $filters): int;

}//end interface
