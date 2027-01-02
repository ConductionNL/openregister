<?php

/**
 * The select queries OrganisationMapper builds on its table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The query half of {@see OrganisationMapper}, split out of it: the selects by UUID
 * and by page that several of its finders start from, and the UUID-keyed reading of
 * a result.
 *
 * @spec exclude helper split out of OrganisationMapper, no capability of its own
 */
final class OrganisationQueries {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db    The database connection.
	 * @param string        $table The organisations table, without prefix.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
	) {
	}//end __construct()

	/**
	 * The query for one organisation by UUID.
	 *
	 * @param string $uuid The organisation UUID.
	 *
	 * @return IQueryBuilder The query.
	 *
	 * @spec exclude helper split out of OrganisationMapper, no capability of its own
	 */
	public function byUuid(string $uuid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->table)
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $qb;
	}//end byUuid()

	/**
	 * Start a select of the table ordered by name and paged as the list query asks.
	 *
	 * @param ListQuery $query The limit and offset.
	 *
	 * @return IQueryBuilder
	 *
	 * @spec exclude helper split out of OrganisationMapper, no capability of its own
	 */
	public function orderedPage(ListQuery $query): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->table)
			->orderBy('name', 'ASC')
			->setMaxResults($query->limitOrNull())
			->setFirstResult(($query->offset ?? 0));

		return $qb;
	}//end orderedPage()

	/**
	 * The organisations of a query result, keyed by UUID.
	 *
	 * @param IResult $result The query result.
	 *
	 * @return array<string, Organisation> The organisations.
	 *
	 * @spec exclude helper split out of OrganisationMapper, no capability of its own
	 */
	public function keyedByUuid(IResult $result): array {
		$organisations = [];
		while (($row = $result->fetch()) !== false) {
			$organisations[$row['uuid']] = (new Organisation())->fromRow($row);
		}

		return $organisations;
	}//end keyedByUuid()
}//end class
