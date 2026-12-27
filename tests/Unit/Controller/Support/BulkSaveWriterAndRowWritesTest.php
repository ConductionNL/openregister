<?php

/**
 * Unit tests for BulkSaveWriter and BulkRowWrites.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Controller\Support\BulkControllerServices;
use OCA\OpenRegister\Controller\Support\BulkPlatform;
use OCA\OpenRegister\Controller\Support\BulkRowWrites;
use OCA\OpenRegister\Controller\Support\BulkSaveResponses;
use OCA\OpenRegister\Controller\Support\BulkSaveWriter;
use OCA\OpenRegister\Controller\Support\BulkSchemaGate;
use OCA\OpenRegister\Controller\Support\BulkStore;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\ObjectStreamingSaveInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The batch writer and the row writes that BulkController delegates to.
 */
class BulkSaveWriterAndRowWritesTest extends TestCase {
	/**
	 * The manage gate the batch asks.
	 *
	 * @var SchemaManageGateInterface&MockObject
	 */
	private SchemaManageGateInterface&MockObject $manage;
	/**
	 * The object service the writes go to.
	 *
	 * @var ObjectStreamingSaveInterface&MockObject
	 */
	private ObjectStreamingSaveInterface&MockObject $objects;
	/**
	 * The connection the atomic batch runs in.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;
	/**
	 * The writer under test.
	 *
	 * @var BulkSaveWriter
	 */
	private BulkSaveWriter $writer;
	/**
	 * The row writes under test.
	 *
	 * @var BulkRowWrites
	 */
	private BulkRowWrites $rows;

	protected function setUp(): void {
		$this->manage  = $this->createMock(SchemaManageGateInterface::class);
		$this->objects = $this->createMock(ObjectStreamingSaveInterface::class);
		$this->db      = $this->createMock(IDBConnection::class);
		$services      = new BulkControllerServices(
			store: new BulkStore(
				registerMapper: $this->createMock(RegisterMapperInterface::class),
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				objectService: $this->objects,
				schemaManageGate: $this->manage,
			),
			platform: new BulkPlatform(
				principal: new SessionPrincipal(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class)
				),
				db: $this->db,
			),
		);
		$gate          = new BulkSchemaGate(services: $services);
		$this->writer  = new BulkSaveWriter(services: $services, gate: $gate);
		$this->rows    = new BulkRowWrites(services: $services, gate: $gate);
	}

	public function testAnAtomicBatchThatThrowsIsRolledBackAndRethrown(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->objects->method('saveObjects')->willThrowException(new RuntimeException('db down'));

		$this->expectExceptionMessage('db down');
		$this->writer->write(data: ['objects' => [['title' => 'a']], 'atomic' => true], resolved: ['register' => 4, 'schema' => 9]);
	}

	public function testAnAtomicBatchOverTheLimitIsRefusedBeforeATransaction(): void {
		$this->db->expects($this->never())->method('beginTransaction');
		$this->objects->expects($this->never())->method('saveObjects');

		$rows     = array_fill(0, BulkSaveResponses::ATOMIC_BATCH_LIMIT + 1, ['title' => 'a']);
		$response = $this->writer->write(data: ['objects' => $rows, 'atomic' => true], resolved: ['register' => 4, 'schema' => 9]);

		$this->assertSame(413, $response->getStatus());
	}

	public function testAStreamedBatchIsForAdministratorsOnly(): void {
		$this->manage->method('callerIsAdministrator')->willReturn(false);
		$this->objects->expects($this->never())->method('saveObjectsStreaming');

		$response = $this->writer->write(data: ['objects' => [['title' => 'a']], 'stream' => true], resolved: ['register' => 4, 'schema' => 9]);

		$this->assertSame(403, $response->getStatus());
		$this->assertStringContainsString('Streaming bulk saves are for administrators', $response->getData()['error']);
	}

	public function testADeleteNamesEachObjectOnce(): void {
		$this->objects->method('getRegister')->willReturn(4);
		$this->objects->method('getSchema')->willReturn(9);
		$this->objects->expects($this->once())->method('deleteObjects')->with(['a', 'b'])
			->willReturn(['deleted_uuids' => ['a', 'b'], 'skipped_uuids' => [], 'cascade_count' => 0]);

		$response = $this->rows->delete(target: new RegisterSchemaRef(register: '4', schema: '9'), data: ['uuids' => ['a', 'b', 'a']]);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $response->getData()['requested_count'], 'a repeated uuid is one deletion');
		$this->assertSame(2, $response->getData()['deleted_count']);
		$this->assertTrue($response->getData()['success']);
	}

	public function testADeleteWithoutUuidsIsRefused(): void {
		$this->objects->method('getRegister')->willReturn(4);
		$this->objects->method('getSchema')->willReturn(9);
		$this->objects->expects($this->never())->method('deleteObjects');

		$response = $this->rows->delete(target: new RegisterSchemaRef(register: '4', schema: '9'), data: ['uuids' => []]);

		$this->assertSame(400, $response->getStatus());
	}
}
