<?php

/**
 * OpenRegister Organisation Chain Query
 *
 * Runs one recursive organisation hierarchy query against the prefixed
 * organisations table and reads its uuid column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCP\IConfig;
use OCP\IDBConnection;

/**
 * Runs a hierarchy query template against the organisations table.
 */
final class OrganisationChainQuery {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db     Database connection
	 * @param IConfig       $config System configuration (DB table prefix)
	 * @param string        $table  The unprefixed organisations table
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IConfig $config,
		private readonly string $table,
	) {
	}//end __construct()

	/**
	 * Execute a hierarchy query template against the prefixed table and read its uuid column.
	 *
	 * @param string $sqlTemplate      The SQL, with `{table}` for the organisations table.
	 * @param string $organisationUuid The organisation UUID bound as :org_uuid.
	 *
	 * @return list<string> The UUIDs in result order.
	 */
	public function uuids(string $sqlTemplate, string $organisationUuid): array {
		$stmt = $this->db->prepare(str_replace('{table}', $this->getTablePrefix() . $this->table, $sqlTemplate));
		$stmt->bindValue(':org_uuid', $organisationUuid);
		$result = $stmt->execute();

		$uuids = [];
		$row = $result->fetch();
		while ($row !== false) {
			$uuids[] = $row['uuid'];
			$row = $result->fetch();
		}

		return $uuids;
	}//end uuids()

	/**
	 * Get table prefix for raw SQL queries
	 *
	 * Nextcloud uses 'oc_' prefix by default but can be customized.
	 * This method ensures we use the correct prefix for raw SQL.
	 *
	 * @return string Table prefix (e.g., 'oc_')
	 */
	private function getTablePrefix(): string {
		return $this->config->getSystemValue('dbtableprefix', 'oc_');
	}//end getTablePrefix()
}//end class
