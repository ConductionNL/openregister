<?php

/**
 * SchemaDeletionService: a failure while reclaiming a deleted schema's tables is logged and answered false.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\SchemaDeletionService;
use OCA\OpenRegister\Service\SchemaDefinitionMappers;
use OCA\OpenRegister\Service\SchemaDeletionStores;
use OCA\OpenRegister\Service\SchemaObjectPorts;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\SchemaDeletionService::class)]
#[CoversClass(\OCA\OpenRegister\Service\WholeTableRowLock::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaDeletionStores::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaDefinitionMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaObjectPorts::class)]
class SchemaDeletionServiceReclaimFailureTest extends TestCase {

	/**
	 * When the table pairs cannot be read, nothing is dropped and the reclaim answers false.
	 *
	 * @return void
	 */
	public function testUnreadableTablePairsAnswerFalseAndLog(): void {
		$magic = $this->createMock(MagicMapper::class);
		$magic->method('getAllRegisterSchemaPairs')->willThrowException(new RuntimeException('catalog offline'));

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('dropTable');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				'[SchemaDeletionService] Could not reclaim magic tables of a deleted schema',
				$this->callback(static fn (array $ctx): bool => $ctx['schemaId'] === 42 && $ctx['error'] === 'catalog offline')
			);

		$service = \OCA\OpenRegister\Tests\Unit\Service\Support\SchemaDeletionServices::make(
			$db,
			new SchemaDeletionStores(
				objects: new SchemaObjectPorts(tables: $magic, reader: $magic, access: new \OCA\OpenRegister\Tests\Unit\Service\Support\FileGuardOnlyAccess()),
				definitions: new SchemaDefinitionMappers(registerMapper: $this->createMock(RegisterMapper::class), schemaMapper: $this->createMock(SchemaMapper::class)),
				auditTrailMapper: $this->createMock(AuditTrailMapper::class)
			),
			$logger
		);

		$schema = new Schema();
		$schema->setId(42);

		$this->assertFalse($service->dropEmptyTablesForSchema($schema));
	}//end testUnreadableTablePairsAnswerFalseAndLog()
}//end class
