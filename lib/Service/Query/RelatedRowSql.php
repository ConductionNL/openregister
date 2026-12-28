<?php

/**
 * Builds the run and the subquery a related-row clause is rendered from.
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

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The SQL pieces every related-row clause and join shares: the run and the subquery.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class RelatedRowSql {

	/**
	 * The alias the list path gives the outer object row, which every clause joins to.
	 */
	public const OUTER_ALIAS = 't';

	/**
	 * The connection and the access rules.
	 *
	 * @param IDBConnection    $db     The connection, read for its platform.
	 * @param LoggerInterface  $logger The logger.
	 * @param RelatedRowAccess $access The access rules for the related rows.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

	/**
	 * A fresh run over the target query, with the engine read from the connection.
	 *
	 * @param RelatedRowFilterTarget $target The query, its register and its organisation scope.
	 *
	 * @return RelatedRowApplyRun
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function applyRun(RelatedRowFilterTarget $target): RelatedRowApplyRun {
		return new RelatedRowApplyRun(
			qb: $target->qb,
			register: $target->register,
			organisationScopeFor: $target->organisationScopeFor,
			engine: (new RelatedRowExistsClause())->engineFor(db: $this->db, logger: $this->logger)
		);
	}//end applyRun()

	/**
	 * The subquery over the related table, with the related schema's access predicate.
	 *
	 * @param RelatedRowApplyRun $run    The run.
	 * @param RelatedRowSource   $source The related table.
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
			outerAlias: self::OUTER_ALIAS,
			storage: RelatedRowExistsClause::STORAGE_COLUMNS,
			textColumns: $source->textColumns()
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
