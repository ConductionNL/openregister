<?php

/**
 * Unit tests for MagicUpsertLog.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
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

/**
 * The bulk upsert's log lines carry the chunk's counts.
 */
#[CoversClass(MagicUpsertLog::class)]
#[UsesClass(MagicTableSql::class)]
#[UsesClass(MagicUpsertChunkRun::class)]
final class MagicUpsertLogTest extends TestCase {

	/**
	 * The logger the lines go to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var MagicUpsertLog
	 */
	private MagicUpsertLog $log;

	/**
	 * Build the log over a mocked logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->log = new MagicUpsertLog(
			new MagicTableSql($this->createMock(IDBConnection::class), $this->createMock(IConfig::class), $this->logger)
		);
	}

	/**
	 * A chunk run on table `cases`, chunk 3.
	 *
	 * @return MagicUpsertChunkRun
	 */
	private function chunk(): MagicUpsertChunkRun {
		$run = new MagicUpsertChunkRun('cases', 3);
		$run->uuids = ['a', 'b', 'c', 'd', 'e'];
		$run->existingUuids = ['a' => true, 'b' => true];
		$run->objectCount = 5;
		return $run;
	}

	/**
	 * Capture the context of the one call to a log level.
	 *
	 * @param string $level   The logger method.
	 * @param string $message The message expected.
	 *
	 * @return \ArrayObject<string, mixed> Filled with the context once logged.
	 */
	private function capture(string $level, string $message): \ArrayObject {
		$seen = new \ArrayObject();
		$this->logger->expects($this->once())->method($level)->willReturnCallback(
			function (string $logged, array $context) use ($seen, $message): void {
				$this->assertSame($message, $logged);
				$seen->exchangeArray($context);
			}
		);
		return $seen;
	}

	/**
	 * The pre-upsert check logs how many uuids exist and how many are new.
	 *
	 * @return void
	 */
	public function testExistingRowsCountsNewUuids(): void {
		$seen = $this->capture('debug', '[MagicBulkHandler] Pre-upsert UUID check');

		$this->log->logExistingRows($this->chunk());

		$this->assertSame(3, $seen['chunk']);
		$this->assertSame(5, $seen['total_uuids']);
		$this->assertSame(2, $seen['existing_uuids']);
		$this->assertSame(3, $seen['new_uuids']);
	}

	/**
	 * A finished upsert logs the table, the object count, the size in KB and a 150-character preview.
	 *
	 * @return void
	 */
	public function testUpsertDoneLogsSizeAndPreview(): void {
		$seen = $this->capture('info', '[MagicBulkHandler] Executed UPSERT chunk');
		$sql = str_repeat('x', 2048) . 'tail';

		$this->log->logUpsertDone($this->chunk(), $sql);

		$this->assertSame('cases', $seen['table']);
		$this->assertSame(5, $seen['objects']);
		$this->assertSame(2.0, $seen['sql_size_kb']);
		$this->assertSame(str_repeat('x', 150), $seen['sql_preview']);
	}

	/**
	 * A failed upsert logs an error naming the table and the failure's message.
	 *
	 * @return void
	 */
	public function testUpsertFailureLogsTheError(): void {
		$seen = $this->capture('error', '[MagicBulkHandler] UPSERT chunk failed');

		$this->log->logUpsertFailure($this->chunk(), new RuntimeException('deadlock'));

		$this->assertSame('cases', $seen['table']);
		$this->assertSame(3, $seen['chunk']);
		$this->assertSame('deadlock', $seen['error']);
	}

	/**
	 * The classification counts each status, zero for a status that did not occur.
	 *
	 * @return void
	 */
	public function testClassificationCountsEachStatus(): void {
		$seen = $this->capture('info', '[MagicBulkHandler] Classification complete (using pre-upsert UUID check)');

		$this->log->logClassification(
			$this->chunk(),
			[
				['object_status' => 'created'],
				['object_status' => 'updated'],
				['object_status' => 'created'],
				['object_status' => 'created'],
			]
		);

		$this->assertSame(5, $seen['uuids_requested']);
		$this->assertSame(4, $seen['objects_returned']);
		$this->assertSame(3, $seen['created']);
		$this->assertSame(1, $seen['updated']);
		$this->assertSame(0, $seen['unchanged']);
	}
}
