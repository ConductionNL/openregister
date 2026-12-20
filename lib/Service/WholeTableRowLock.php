<?php

/**
 * OpenRegister WholeTableRowLock
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCP\IDBConnection;
use PDO;

/**
 * Holds every row of a register/schema table until the transaction of a whole-table delete ends.
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
 */
final class WholeTableRowLock {

	/**
	 * How long the delete waits for a row another writer holds, on PostgreSQL.
	 *
	 * PostgreSQL waits without limit by default; MariaDB and MySQL give up after
	 * innodb_lock_wait_timeout (50 s). Past it the delete fails and rolls back whole.
	 */
	public const LOCK_TIMEOUT = '50s';

	/**
	 * Constructor.
	 *
	 * @param ObjectTablesInterface $tables Names the magic table.
	 * @param IDBConnection         $db     Holds the rows of the table.
	 */
	public function __construct(
		private readonly ObjectTablesInterface $tables,
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Take a row lock on every row of the table, until the transaction ends.
	 *
	 * A plain read holds nothing: a lock or freeze committed after it would be missed.
	 * SQLite has no row locks and no FOR UPDATE, and it runs one writer at a time.
	 * On PostgreSQL the wait for a held row is bounded for the rest of the transaction.
	 *
	 * @param Register $register The register context.
	 * @param Schema   $schema   The schema context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
	 */
	public function hold(Register $register, Schema $schema): void {
		$provider = $this->db->getDatabaseProvider();
		if ($provider === IDBConnection::PLATFORM_SQLITE) {
			return;
		}

		if ($provider === IDBConnection::PLATFORM_POSTGRES) {
			$this->db->executeStatement("SET LOCAL lock_timeout = '".self::LOCK_TIMEOUT."'");
		}

		$query = $this->db->getQueryBuilder();
		$query->select('_uuid')
			->from($this->tables->getTableNameForRegisterSchema(register: $register, schema: $schema))
			->where($query->expr()->eq('_register', $query->createNamedParameter($register->getId(), PDO::PARAM_INT)))
			->andWhere($query->expr()->eq('_schema', $query->createNamedParameter($schema->getId(), PDO::PARAM_INT)));

		$this->db->executeQuery($query->getSQL().' FOR UPDATE', $query->getParameters(), $query->getParameterTypes())->closeCursor();
	}//end hold()
}//end class
