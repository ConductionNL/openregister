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

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;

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
	 * Names, checks, empties and drops the magic tables.
	 *
	 * @var ObjectTablesInterface
	 */
	public readonly ObjectTablesInterface $tables;

	/**
	 * Reads and counts the rows of a magic table.
	 *
	 * @var ObjectReaderInterface
	 */
	public readonly ObjectReaderInterface $reader;

	/**
	 * Refuses a whole-table delete over an archived or frozen row.
	 *
	 * @var ObjectAccessInterface
	 */
	public readonly ObjectAccessInterface $access;

	/**
	 * Register mapper.
	 *
	 * @var RegisterMapperInterface
	 */
	public readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema mapper.
	 *
	 * @var SchemaMapperInterface
	 */
	public readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Bundle the collaborators.
	 *
	 * @param SchemaObjectPorts         $objects          The Core object ports: tables, reader and access check.
	 * @param SchemaDefinitionMappers   $definitions      The register and schema mappers.
	 * @param AuditTrailMapperInterface $auditTrailMapper Audit trail mapper.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function __construct(
		SchemaObjectPorts $objects,
		SchemaDefinitionMappers $definitions,
		public readonly AuditTrailMapperInterface $auditTrailMapper,
	) {
		$this->tables         = $objects->tables;
		$this->reader         = $objects->reader;
		$this->access         = $objects->access;
		$this->registerMapper = $definitions->registerMapper;
		$this->schemaMapper   = $definitions->schemaMapper;
	}//end __construct()
}//end class
