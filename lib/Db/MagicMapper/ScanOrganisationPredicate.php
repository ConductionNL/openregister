<?php

/**
 * ScanOrganisationPredicate: the organisation boundary of a scan, rendered as SQL.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Renders an organisation scope (OrganisationScopeResolverInterface) on a scan's organisation column.
 *
 * SQL `=` never matches NULL, so the org-less modes are spelled out rather
 * than flattened into an equality. Moved out of AggregationRunner so the
 * query plan executor applies the same boundary in every scan.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanOrganisationPredicate {

	/**
	 * The predicate for a scope, or null for a mode this SQL cannot express.
	 *
	 * SCOPE_ALL yields a predicate with empty SQL: no boundary applies.
	 *
	 * @param array{mode: string, uuids: array<int, string>} $scope  The organisation scope
	 * @param string                                         $column The quoted organisation column
	 *
	 * @return ScanPredicate|null
	 */
	public static function forScope(array $scope, string $column): ?ScanPredicate {
		return match ($scope['mode']) {
			OrganisationScopeResolverInterface::SCOPE_ALL => new ScanPredicate(sql: ''),
			OrganisationScopeResolverInterface::SCOPE_NONE => new ScanPredicate(sql: '1 = 0'),
			OrganisationScopeResolverInterface::SCOPE_NULL_ONLY => new ScanPredicate(sql: $column.' IS NULL'),
			OrganisationScopeResolverInterface::SCOPE_IN, OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL => self::inList(scope: $scope, column: $column),
			default => null,
		};
	}//end forScope()

	/**
	 * The `IN` predicate, with the org-less rows for SCOPE_IN_OR_NULL.
	 *
	 * An empty list matches no row (`1 = 0`), because `IN ()` is not valid SQL.
	 *
	 * @param array{mode: string, uuids: array<int, string>} $scope  The organisation scope
	 * @param string                                         $column The quoted organisation column
	 *
	 * @return ScanPredicate
	 */
	private static function inList(array $scope, string $column): ScanPredicate {
		$uuids = array_values($scope['uuids']);
		$sql   = '1 = 0';
		if ($uuids !== []) {
			$sql = $column.' IN ('.implode(', ', array_fill(0, count($uuids), '?')).')';
		}

		if ($scope['mode'] === OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL) {
			$sql = '('.$sql.' OR '.$column.' IS NULL)';
		}

		return new ScanPredicate(sql: $sql, bindings: $uuids);
	}//end inList()
}//end class
