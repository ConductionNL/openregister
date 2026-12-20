<?php

/**
 * The object, register, schema and audit trail mappers a schema-wide delete goes through.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCP\IDBConnection;

/**
 * The object, register, schema and audit trail mappers a schema-wide delete goes through.
 *
 * Objects are read, counted and removed through the Core object ports; the audit trail is
 * Compliance's own mapper.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final class SchemaDeletionStores {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ObjectTablesInterface   $tables           Names, checks, empties and drops the magic tables.
	 * @param ObjectReaderInterface   $reader           Reads and counts the rows of a magic table.
	 * @param ObjectAccessInterface   $access           Refuses a whole-table delete over an archived or frozen row.
	 * @param RegisterMapperInterface $registerMapper   Register mapper.
	 * @param SchemaMapperInterface   $schemaMapper     Schema mapper.
	 * @param AuditTrailMapper        $auditTrailMapper Audit trail mapper.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function __construct(
		public readonly ObjectTablesInterface $tables,
		public readonly ObjectReaderInterface $reader,
		public readonly ObjectAccessInterface $access,
		public readonly RegisterMapperInterface $registerMapper,
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly AuditTrailMapper $auditTrailMapper,
	) {
	}//end __construct()

	/**
	 * The guard of a schema teardown, reading and holding the rows through these stores.
	 *
	 * @param IDBConnection $db The connection the teardown runs its transaction on.
	 *
	 * @return SchemaTeardownGuard
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-a-frozen-record-cannot-be-deleted
	 */
	public function teardownGuard(IDBConnection $db): SchemaTeardownGuard {
		$rows = new WholeTableRows(
			reader: $this->reader,
			tables: $this->tables,
			access: $this->access,
			lock: new WholeTableRowLock(tables: $this->tables, db: $db)
		);
		return new SchemaTeardownGuard(rows: $rows, db: $db, audit: $this->auditTrailMapper);
	}//end teardownGuard()
}//end class
