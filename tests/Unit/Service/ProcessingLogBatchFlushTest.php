<?php

/**
 * Processing-log emission: the entries of one request are buffered and flushed as one batched insert.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ProcessingLogMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCA\OpenRegister\Service\ProcessingLogService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ProcessingLogService::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProcessingConfigResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\ReadCaptureRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\ProcessingAnnotationReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ProcessingLogBatchFlushTest extends TestCase {

	/**
	 * The log mapper.
	 *
	 * @var ProcessingLogMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $logMapper;

	/**
	 * The service under test, on a schema that opted in to read logging.
	 *
	 * @var ProcessingLogService
	 */
	private ProcessingLogService $service;

	/**
	 * Build the service with an opted-in schema and a resolvable activity.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logMapper = $this->createMock(originalClassName: ProcessingLogMapper::class);

		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-processing' => ['logReads' => true, 'attribution' => ['default' => 'act']]]);
		$schemas = $this->createMock(originalClassName: SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$register = new Register();
		$register->setConfiguration([]);
		$registers = $this->createMock(originalClassName: RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$activity = new Verwerkingsactiviteit();
		$activity->setUuid('act-uuid');
		$activity->setStatus('published');
		$activities = $this->createMock(originalClassName: VerwerkingsactiviteitMapper::class);
		$activities->method('resolveReference')->willReturn($activity);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->service = new ProcessingLogService(
			logMapper: $this->logMapper,
			vrwMapper: $activities,
			catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(originalClassName: MagicMapperInterface::class)),
			userSession: $session,
			logger: new NullLogger()
		);
	}//end setUp()

	/**
	 * An object on the opted-in schema.
	 *
	 * @param string $uuid The object uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('5');
		$object->setRegister('3');
		$object->setOrganisation('org-1');
		$object->setObject([]);

		return $object;
	}//end object()

	/**
	 * A detail read and two relation reads are buffered during the request and flushed in one batched insert.
	 *
	 * @return void
	 */
	public function testOneRequestFlushesAsOneBatch(): void {
		foreach (['detail', 'relation-1', 'relation-2'] as $uuid) {
			$this->service->recordRead(object: $this->object(uuid: $uuid), read: new ProcessingRead());
		}

		$this->assertSame(expected: 3, actual: $this->service->pendingCount());

		$this->logMapper->expects($this->once())->method('insertBatch')->willReturnCallback(
			function (array $entries): int {
				$this->assertSame(expected: ['detail', 'relation-1', 'relation-2'], actual: array_map(static fn ($entry) => $entry->getObjectUuid(), $entries));
				return count($entries);
			}
		);

		$this->assertSame(expected: 3, actual: $this->service->flush());
		$this->assertSame(expected: 0, actual: $this->service->pendingCount());
	}//end testOneRequestFlushesAsOneBatch()

	/**
	 * Reading never inserts per entry: the mapper is not touched until the flush.
	 *
	 * @return void
	 */
	public function testNothingIsInsertedWhileTheRequestRenders(): void {
		$this->logMapper->expects($this->never())->method('insertBatch');
		$this->logMapper->expects($this->never())->method('insert');

		$this->service->recordRead(object: $this->object(uuid: 'detail'), read: new ProcessingRead());
		$this->service->recordRead(object: $this->object(uuid: 'relation-1'), read: new ProcessingRead());

		$this->assertSame(expected: 2, actual: $this->service->pendingCount());
	}//end testNothingIsInsertedWhileTheRequestRenders()

	/**
	 * A flush with nothing buffered writes nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyBufferFlushesNothing(): void {
		$this->logMapper->expects($this->never())->method('insertBatch');

		$this->assertSame(expected: 0, actual: $this->service->flush());
	}//end testAnEmptyBufferFlushesNothing()
}//end class
