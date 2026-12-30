<?php

/**
 * SchemaDeletionStoresTest: the stores take two bundles and expose every collaborator unswapped.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Service\SchemaDefinitionMappers;
use OCA\OpenRegister\Service\SchemaDeletionStores;
use OCA\OpenRegister\Service\SchemaObjectPorts;
use PHPUnit\Framework\TestCase;

/**
 * Every collaborator lands on the property of its own name.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
class SchemaDeletionStoresTest extends TestCase {
	/**
	 * The object ports, the definition mappers and the audit trail end up where the delete reads them.
	 *
	 * @return void
	 */
	public function testEachCollaboratorComesFromItsBundle(): void {
		$tables    = $this->createMock(ObjectTablesInterface::class);
		$reader    = $this->createMock(ObjectReaderInterface::class);
		$access    = $this->createMock(ObjectAccessInterface::class);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$audit     = $this->createMock(AuditTrailMapperInterface::class);

		$stores = new SchemaDeletionStores(
			objects: new SchemaObjectPorts(tables: $tables, reader: $reader, access: $access),
			definitions: new SchemaDefinitionMappers(registerMapper: $registers, schemaMapper: $schemas),
			auditTrailMapper: $audit
		);

		self::assertSame($tables, $stores->tables);
		self::assertSame($reader, $stores->reader);
		self::assertSame($access, $stores->access);
		self::assertSame($registers, $stores->registerMapper);
		self::assertSame($schemas, $stores->schemaMapper);
		self::assertSame($audit, $stores->auditTrailMapper);
	}//end testEachCollaboratorComesFromItsBundle()
}//end class
