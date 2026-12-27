<?php

/**
 * Builds the SQL pieces of a related-row filter.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The table lookups and the correlated subquery a related-row filter adds to a query.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowSubqueries {

	/**
	 * The table lookups and the access rules.
	 *
	 * @param RelatedRowLookups $lookups The register/schema-to-table resolver.
	 * @param RelatedRowAccess  $access  The access predicate for the related rows.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

	/**
	 * Whether the table of a register and schema exists.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool
	 */
	public function tableExists(Register $register, Schema $schema): bool {
		return $this->lookups->tableHandler->existsTableForRegisterSchema(register: $register, schema: $schema);
	}//end tableExists()

	/**
	 * The table name of a register and schema.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string
	 */
	public function tableName(Register $register, Schema $schema): string {
		return $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $schema);
	}//end tableName()

	/**
	 * Make the query match nothing when the related table does not exist yet.
	 *
	 * No table means no related row exists, so a filter on one can match nothing.
	 *
	 * @param RelatedRowApplyRun $run      The pass.
	 * @param Schema             $schema   The related schema.
	 * @param Register           $register The register its rows live in.
	 *
	 * @return bool True when the query was made to match nothing.
	 */
	public function matchesNothing(RelatedRowApplyRun $run, Schema $schema, Register $register): bool {
		if ($this->tableExists(register: $register, schema: $schema) === true) {
			return false;
		}

		$run->qb->andWhere($run->qb->createFunction('1 = 0'));
		return true;
	}//end matchesNothing()

	/**
	 * The correlated subquery over a related table, under that table's own access predicate.
	 *
	 * @param RelatedRowApplyRun $run    The pass.
	 * @param RelatedRowSource   $source The related table.
	 *
	 * @return RelatedRowSubquery
	 */
	public function subquery(RelatedRowApplyRun $run, RelatedRowSource $source): RelatedRowSubquery {
		$target = new RelatedRowSqlTarget(
			engine: $run->engine,
			// Raw SQL gets no automatic table prefix; Nextcloud's connection
			// replaces `*PREFIX*` with the instance's (`oc_` by default).
			table: '*PREFIX*'.$source->tableName,
			outerAlias: RelatedRowQueryApplier::OUTER_ALIAS,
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
