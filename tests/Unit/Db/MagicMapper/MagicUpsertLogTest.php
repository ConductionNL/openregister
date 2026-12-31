<?php

/**
 * MagicUpsertLog: the bulk upsert's log lines carry the chunk's counts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun;
use OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertChunkRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
final class MagicUpsertLogTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private MagicUpsertLog $log;

	private MagicUpsertChunkRun $run;

	/**
	 * Chunk 3 of table zaken: three uuids asked, one of them stored already, two objects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->log = new MagicUpsertLog(new MagicTableSql($this->createMock(IDBConnection::class), $this->createMock(IConfig::class), $this->logger));
		$this->run = new MagicUpsertChunkRun(tableName: 'zaken', chunkNumber: 3);
		$this->run->uuids = ['a', 'b', 'c'];
		$this->run->existingUuids = ['b'];
		$this->run->objectCount = 2;
	}//end setUp()

	/**
	 * The pre-upsert check logs the asked, existing and new uuid counts.
	 *
	 * @return void
	 */
	public function testExistingRows(): void {
		$this->logger->expects($this->once())->method('debug')->with(
			'[MagicBulkHandler] Pre-upsert UUID check',
			$this->callback(static fn (array $c): bool => $c['chunk'] === 3 && $c['total_uuids'] === 3 && $c['existing_uuids'] === 1 && $c['new_uuids'] === 2)
		);

		$this->log->logExistingRows($this->run);
	}//end testExistingRows()

	/**
	 * A finished upsert logs the table, the object count, the statement's size and its first 150 characters.
	 *
	 * @return void
	 */
	public function testUpsertDone(): void {
		$sql = str_repeat('x', 2048);
		$this->logger->expects($this->once())->method('info')->with(
			'[MagicBulkHandler] Executed UPSERT chunk',
			$this->callback(static fn (array $c): bool => $c['chunk'] === 3 && $c['objects'] === 2 && $c['table'] === 'zaken'
				&& $c['sql_size_kb'] === 2.0 && $c['sql_preview'] === str_repeat('x', 150))
		);

		$this->log->logUpsertDone($this->run, $sql);
	}//end testUpsertDone()

	/**
	 * A failed upsert logs the table and the error.
	 *
	 * @return void
	 */
	public function testUpsertFailure(): void {
		$this->logger->expects($this->once())->method('error')->with(
			'[MagicBulkHandler] UPSERT chunk failed',
			$this->callback(static fn (array $c): bool => $c['chunk'] === 3 && $c['table'] === 'zaken' && $c['error'] === 'deadlock')
		);

		$this->log->logUpsertFailure($this->run, new RuntimeException('deadlock'));
	}//end testUpsertFailure()

	/**
	 * The classification counts each status, zero for a status nobody has.
	 *
	 * @return void
	 */
	public function testClassification(): void {
		$this->logger->expects($this->once())->method('info')->with(
			'[MagicBulkHandler] Classification complete (using pre-upsert UUID check)',
			$this->callback(static fn (array $c): bool => $c['chunk'] === 3 && $c['uuids_requested'] === 3 && $c['objects_returned'] === 4
				&& $c['created'] === 2 && $c['updated'] === 1 && $c['unchanged'] === 0)
		);

		$this->log->logClassification($this->run, [
			['object_status' => 'created'],
			['object_status' => 'updated'],
			['object_status' => 'created'],
			['object_status' => 'deleted'],
		]);
	}//end testClassification()
}//end class
