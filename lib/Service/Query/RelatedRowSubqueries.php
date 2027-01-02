<?php

/**
 * The EXISTS subquery over one related table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;


/**
 * The EXISTS subquery over one related table, under that table's own access predicate.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowSubqueries {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowAccess $access The access rules for the related rows.
	 * @param string           $engine The SQL engine the clauses are rendered for.
	 */
	public function __construct(
		private readonly RelatedRowAccess $access,
		public readonly string $engine,
	) {
	}//end __construct()

	/**
	 * The EXISTS subquery over one related table, under that table's own access predicate.
	 *
	 * @param RelatedRowApplyRun $run    The query and engine.
	 * @param RelatedRowSource   $source The related schema, its table, its alias and its organisation scope.
	 *
	 * @return RelatedRowSubquery
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function subquery(RelatedRowApplyRun $run, RelatedRowSource $source): RelatedRowSubquery {
		$target = new RelatedRowSqlTarget(
			engine: $run->engine,
			// Raw SQL gets no automatic table prefix; Nextcloud's connection
			// replaces `*PREFIX*` with the instance's (`oc_` by default).
			table: '*PREFIX*'.$source->tableName,
			outerAlias: RelatedRowSqlParts::OUTER_ALIAS,
			layout: new RelatedRowStorage(shape: RelatedRowExistsClause::STORAGE_COLUMNS, textColumns: $source->textColumns())
		);

		// 🔴 THE ACCESS PREDICATE FOR THE RELATED SCHEMA, NOT THE OUTER ONE.
		// The two schemas have different authorization blocks, and reusing the
		// outer query's predicate would decide who may read case properties by
		// asking who may read cases.
		$inner = new RelatedRowInnerRow(
			alias: $source->alias,
			accessPredicate: $this->access->predicate(qb: $run->qb, source: $source),
			parameterPrefix: $source->alias
		);

		return new RelatedRowSubquery(target: $target, inner: $inner);
	}//end subquery()
}//end class
