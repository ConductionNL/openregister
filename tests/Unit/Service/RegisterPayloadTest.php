<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\RegisterPayload;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * RegisterPayload serializes registers and only counts objects when `schemas` and `@self.stats` are both asked for.
 *
 * The counting itself is pinned by RegisterServiceSerializedGoldenTest and RegisterServiceSchemaObjectCountsGoldenTest.
 */
#[CoversClass(RegisterPayload::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Serializer\RegisterSerializer::class)]
final class RegisterPayloadTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemaMapper;

	private IDBConnection&MockObject $db;

	private RegisterPayload $payload;

	protected function setUp(): void {
		$this->schemaMapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$this->db           = $this->createMock(originalClassName: IDBConnection::class);
		$logger             = $this->createMock(originalClassName: LoggerInterface::class);
		$this->payload      = new RegisterPayload(
			serializer: new RegisterSerializer(schemaMapper: $this->schemaMapper, logger: $logger),
			schemaMapper: $this->schemaMapper,
			db: $this->db,
			logger: $logger
		);
	}//end setUp()

	/**
	 * Without `@self.stats` no schema is looked up for stats and no table is read.
	 *
	 * @return void
	 */
	public function testWithoutStatsNothingIsCounted(): void {
		$this->schemaMapper->expects($this->never())->method('find');
		$this->db->expects($this->never())->method('prepare');

		$out = $this->payload->one(register: $this->register(id: 7), _extend: []);

		$this->assertSame(expected: 7, actual: $out['id']);
		$this->assertSame(expected: [20], actual: $out['schemas']);
	}//end testWithoutStatsNothingIsCounted()

	/**
	 * A page without stats serializes every register in order.
	 *
	 * @return void
	 */
	public function testAPageSerializesEveryRegisterInOrder(): void {
		$this->db->expects($this->never())->method('prepare');

		$out = $this->payload->page(registers: [$this->register(id: 7), $this->register(id: 8)], _extend: ['@self.stats']);

		$this->assertSame(expected: [7, 8], actual: array_column($out, 'id'));
	}//end testAPageSerializesEveryRegisterInOrder()

	/**
	 * No schemas means no counts and no query.
	 *
	 * @return void
	 */
	public function testNoSchemasMeansNoCounts(): void {
		$this->db->expects($this->never())->method($this->anything());

		$this->assertSame(expected: [], actual: $this->payload->counts(registerId: 7, schemas: []));
	}//end testNoSchemasMeansNoCounts()

	/**
	 * A register with an id and one schema id.
	 *
	 * @param int $id The register's id.
	 *
	 * @return Register The register.
	 */
	private function register(int $id): Register {
		$register = new Register();
		(new ReflectionProperty($register, 'id'))->setValue($register, $id);
		$register->setSchemas([20]);

		return $register;
	}//end register()
}//end class
