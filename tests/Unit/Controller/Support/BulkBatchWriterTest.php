<?php

/**
 * BulkBatchWriter unit tests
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkBatchWriter;
use OCA\OpenRegister\Controller\Support\BulkGates;
use OCA\OpenRegister\Controller\Support\BulkSaveBatch;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(BulkBatchWriter::class)]
#[UsesClass(BulkGates::class)]
#[UsesClass(BulkSaveBatch::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkSaveResponses::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
final class BulkBatchWriterTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private IDBConnection&MockObject $db;

	private SchemaManageGateInterface&MockObject $gate;

	private BulkBatchWriter $writer;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->db      = $this->createMock(IDBConnection::class);
		$this->gate    = $this->createMock(SchemaManageGateInterface::class);

		$gates = new BulkGates(
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			registerMapper: $this->createMock(RegisterMapperInterface::class),
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
			schemaManageGate: $this->gate
		);

		$this->writer = new BulkBatchWriter(objectService: $this->objects, db: $this->db, gates: $gates);
	}//end setUp()

	public function testACheckedBatchCarriesTheBatchDefaultsValidationOnAndEventsOff(): void {
		$options = (new BulkSaveBatch(objects: [], register: 3, schema: 4, partial: false))->checkedOptions();

		$this->assertSame(3, $options->defaults->register);
		$this->assertSame(4, $options->defaults->schema);
		$this->assertTrue($options->validation);
		$this->assertFalse($options->events);
	}//end testACheckedBatchCarriesTheBatchDefaultsValidationOnAndEventsOff()

	public function testAnAtomicBatchOverTheLimitIsRefusedBeforeAnyTransaction(): void {
		$this->db->expects($this->never())->method('beginTransaction');
		$this->objects->expects($this->never())->method('saveObjects');

		$rows     = array_fill(0, 1001, ['name' => 'a']);
		$response = $this->writer->writeRequestedBatch(data: ['objects' => $rows, 'atomic' => true], resolved: ['register' => 1, 'schema' => 2]);

		$this->assertSame(413, $response->getStatus());
		$this->assertSame(1000, $response->getData()['limit']);
		$this->assertSame(1001, $response->getData()['requested_count']);
	}//end testAnAtomicBatchOverTheLimitIsRefusedBeforeAnyTransaction()

	public function testAnAtomicBatchThatSavesCleanlyIsCommitted(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');
		$this->objects->method('saveObjects')->willReturn(['statistics' => ['saved' => 1], 'saved' => [['name' => 'a']]]);

		$response = $this->writer->writeRequestedBatch(data: ['objects' => [['name' => 'a']], 'atomic' => true], resolved: ['register' => 1, 'schema' => 2]);

		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['atomic']);
	}//end testAnAtomicBatchThatSavesCleanlyIsCommitted()

	public function testAnAtomicBatchThatThrowsIsRolledBackAndTheErrorPropagates(): void {
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->objects->method('saveObjects')->willThrowException(new \RuntimeException('disk full'));

		$this->expectException(\RuntimeException::class);

		$this->writer->writeRequestedBatch(data: ['objects' => [['name' => 'a']], 'atomic' => true], resolved: ['register' => 1, 'schema' => 2]);
	}//end testAnAtomicBatchThatThrowsIsRolledBackAndTheErrorPropagates()

	public function testAStreamedBatchIsRefusedForANonAdministrator(): void {
		$this->gate->method('callerIsAdministrator')->willReturn(false);

		$response = $this->writer->writeRequestedBatch(data: ['objects' => [['name' => 'a']], 'stream' => true], resolved: ['register' => 1, 'schema' => 2]);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('Streaming bulk saves are for administrators. Send the batch without "stream".', $response->getData()['error']);
	}//end testAStreamedBatchIsRefusedForANonAdministrator()

	public function testAnAtomicBatchWithARefusedRowIsRolledBackWith422(): void {
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->objects->method('saveObjects')->willReturn(['statistics' => ['saved' => 0, 'invalid' => 1], 'invalid' => [['index' => 0, 'error' => 'name is required']]]);

		$response = $this->writer->writeRequestedBatch(data: ['objects' => [['name' => '']], 'atomic' => true], resolved: ['register' => 1, 'schema' => 2]);

		$this->assertSame(422, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
		$this->assertSame(0, $response->getData()['saved_count']);
	}//end testAnAtomicBatchWithARefusedRowIsRolledBackWith422()
}//end class
