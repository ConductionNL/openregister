<?php

/**
 * RbacRowPredicate
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The access predicate for a raw query over one magic table, unaliased.
 *
 * The single-table sibling of {@see MagicRbacHandler::buildRbacPredicateForAlias()},
 * for a caller that writes its own `SELECT ... FROM <magic table> WHERE ...`
 * (the aggregation fast path) and must count exactly the rows a list read
 * returns. It is built on {@see MagicRbacQueryInterface::buildRbacConditionsSql()},
 * so there is one evaluator of the rule grammar, not two.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class RbacRowPredicate {

	/**
	 * The predicate no row meets.
	 *
	 * @var string
	 */
	public const NONE = '1 = 0';

	/**
	 * Constructor.
	 *
	 * @param MagicRbacQueryInterface $rbac The RBAC handler whose conditions the predicate joins.
	 */
	public function __construct(
		private readonly MagicRbacQueryInterface $rbac
	) {
	}//end __construct()

	/**
	 * The row predicate of one access call.
	 *
	 * @param RbacAccessCall $call The schema of the table being read, the action the rows are filtered for and
	 *                             the bare magic table being read (a `_status` column it lacks is left out of
	 *                             the draft predicate).
	 *
	 * @return string|null Null when no row restriction applies (an admin); otherwise
	 *                     a non-empty predicate safe to AND into a WHERE, `1 = 0`
	 *                     for deny-all (never an empty string, which would admit
	 *                     everything).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function forCall(RbacAccessCall $call): ?string {
		$result = $this->rbac->buildRbacConditionsSql(call: $call);
		if (($result['bypass'] ?? false) === true) {
			return null;
		}

		$conditions = ($result['conditions'] ?? []);
		if ($conditions === []) {
			return self::NONE;
		}

		return '('.implode(' OR ', $conditions).')';
	}//end forCall()
}//end class
