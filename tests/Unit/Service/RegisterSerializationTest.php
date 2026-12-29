<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\RegisterSerialization;
use OCA\OpenRegister\Service\RegisterServiceStorage;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * RegisterSerialization applies `_extend` and only counts schema objects when stats are asked.
 */
class RegisterSerializationTest extends TestCase {

	private SchemaMapper&MockObject $schemaMapper;

	private IDBConnection&MockObject $db;

	private RegisterSerialization $serialization;

	protected function setUp(): void {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->db           = $this->createMock(IDBConnection::class);
		$logger             = $this->createMock(LoggerInterface::class);

		$this->serialization = new RegisterSerialization(
			storage: new RegisterServiceStorage(
				db: $this->db,
				catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->schemaMapper, tables: $this->createMock(MagicMapperInterface::class))
			),
			serializer: new RegisterSerializer($this->schemaMapper, $logger),
			logger: $logger
		);
	}//end setUp()

	public function testNoSchemasCountNothing(): void {
		$this->db->expects($this->never())->method('prepare');

		$this->assertSame([], $this->serialization->counts(registerId: 7, schemas: []));
	}//end testNoSchemasCountNothing()

	public function testOneRegisterWithSchemasButNoStatsTouchesNoTables(): void {
		$this->schemaMapper->method('find')->willReturnCallback(fn ($id): Schema => $this->schema(id: (int)$id));
		$this->db->expects($this->never())->method('prepare');

		$out = $this->serialization->one(register: $this->register(id: 7, schemas: [20]), _extend: ['schemas']);

		$this->assertSame(20, $out['schemas'][0]['id']);
		$this->assertArrayNotHasKey('stats', $out['schemas'][0]);
	}//end testOneRegisterWithSchemasButNoStatsTouchesNoTables()

	public function testAPageWithoutStatsSerializesEveryRegisterAndCountsNothing(): void {
		$this->db->expects($this->never())->method('prepare');

		$out = $this->serialization->page(
			registers: [$this->register(id: 7, schemas: []), $this->register(id: 8, schemas: [])],
			_extend: []
		);

		$this->assertCount(2, $out);
		$this->assertSame([7, 8], array_column($out, 'id'));
	}//end testAPageWithoutStatsSerializesEveryRegisterAndCountsNothing()

	private function register(int $id, array $schemas): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSchemas($schemas);

		return $register;
	}//end register()

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('s' . $id);

		return $schema;
	}//end schema()
}//end class
