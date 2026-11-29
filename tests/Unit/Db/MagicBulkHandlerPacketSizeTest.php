<?php

/**
 * Unit tests for when MagicBulkHandler reads max_allowed_packet.
 *
 * Every request that touches objects builds this handler, and almost none of
 * them write in bulk, so building it reads nothing from the database. The
 * first bulk write that sizes its chunks reads the setting once; later chunk
 * sizing on the same handler reuses it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace Unit\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCP\DB\IResult;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @spec openspec/changes/boot-reads-only-what-the-page-uses/tasks.md
 */
class MagicBulkHandlerPacketSizeTest extends TestCase {

	private IDBConnection&MockObject $db;

	/**
	 * A handler over a MySQL connection whose max_allowed_packet is $bytes.
	 *
	 * @param int $bytes The packet size the database answers.
	 *
	 * @return MagicBulkHandler
	 */
	private function handler(int $bytes): MagicBulkHandler {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(['Variable_name' => 'max_allowed_packet', 'Value' => (string)$bytes]);
		$this->db->method('executeQuery')->willReturn($result);
		$logger = $this->createMock(LoggerInterface::class);

		return new MagicBulkHandler(
			new MagicTableSql($this->db, $this->createMock(IConfig::class), $logger),
			$this->createMock(IEventDispatcher::class),
			new DateTimeNormalizer($logger)
		);
	}//end handler()

	/**
	 * The chunk size the handler picks for these objects.
	 *
	 * @param MagicBulkHandler $handler The handler.
	 * @param array            $objects The objects.
	 *
	 * @return int
	 */
	private function chunkSize(MagicBulkHandler $handler, array $objects): int {
		$method = new ReflectionMethod(objectOrMethod: $handler, method: 'calculateOptimalChunkSize');
		return $method->invoke($handler, $objects);
	}//end chunkSize()

	/**
	 * Building the handler reads nothing; the first chunk sizing reads the setting once.
	 *
	 * @return void
	 */
	public function testThePacketSizeIsReadOnTheFirstBulkWriteOnly(): void {
		$handler = $this->handler(bytes: 67108864);
		$this->db->expects($this->once())
			->method('executeQuery')
			->with($this->stringContains('max_allowed_packet'));

		$objects = array_fill(0, 3, ['name' => str_repeat('x', 200000)]);
		$this->chunkSize(handler: $handler, objects: $objects);
		$this->chunkSize(handler: $handler, objects: $objects);
	}//end testThePacketSizeIsReadOnTheFirstBulkWriteOnly()

	/**
	 * A handler that never writes in bulk never asks the database.
	 *
	 * @return void
	 */
	public function testBuildingTheHandlerAsksTheDatabaseNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('executeQuery');
		$db->expects($this->never())->method('getDatabaseProvider');
		$logger = $this->createMock(LoggerInterface::class);

		$handler = new MagicBulkHandler(
			new MagicTableSql($db, $this->createMock(IConfig::class), $logger),
			$this->createMock(IEventDispatcher::class),
			new DateTimeNormalizer($logger)
		);

		$this->assertInstanceOf(expected: MagicBulkHandler::class, actual: $handler);
	}//end testBuildingTheHandlerAsksTheDatabaseNothing()

	/**
	 * The chunk size still follows the packet size and its buffer: a 64 MB packet at
	 * 50% over 200 kB objects allows 167 rows; a 16 MB packet at 30% allows 25.
	 *
	 * @return void
	 */
	public function testTheChunkSizeFollowsThePacketSize(): void {
		$objects = array_fill(0, 3, ['name' => str_repeat('x', 199988)]);

		$this->assertSame(expected: 167, actual: $this->chunkSize(handler: $this->handler(bytes: 67108864), objects: $objects));
		$this->assertSame(expected: 25, actual: $this->chunkSize(handler: $this->handler(bytes: 16777216), objects: $objects));
	}//end testTheChunkSizeFollowsThePacketSize()
}//end class
