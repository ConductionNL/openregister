<?php

/**
 * MagicBulkHandler reads max_allowed_packet on the first bulk write, once, and never when built.
 *
 * Every OpenRegister request builds the handler (MagicMapper wires it), and almost
 * none writes in bulk; the constructor used to run `SHOW VARIABLES` on each of them.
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
 *
 * @spec openspec/changes/bulk-packet-size-read-on-first-bulk-write/specs/upgrade-performance/spec.md#requirement-a-request-that-writes-nothing-in-bulk-does-not-read-the-packet-size
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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

class MagicBulkHandlerPacketSizeLazyTest extends TestCase {

	/**
	 * The connection the handler reads the packet size through.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	private function makeHandler(): MagicBulkHandler {
		$logger = $this->createMock(LoggerInterface::class);

		return new MagicBulkHandler(
			new MagicTableSql($this->db, $this->createMock(IConfig::class), $logger),
			$this->createMock(IEventDispatcher::class),
			new DateTimeNormalizer($logger)
		);
	}

	private function chunkSize(MagicBulkHandler $handler, array $objects): int {
		$method = new ReflectionMethod(MagicBulkHandler::class, 'calculateOptimalChunkSize');
		$method->setAccessible(true);

		return $method->invoke($handler, $objects);
	}

	public function testBuildingTheHandlerReadsNothing(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$this->db->expects($this->never())->method('executeQuery');

		$this->makeHandler();
	}

	public function testTheFirstBulkSizingReadsThePacketSizeOnceAndSizesFromIt(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$result = $this->createMock(IResult::class);
		// 1 MB: the 30% buffer applies, so 300 KB per chunk.
		$result->method('fetch')->willReturn(['Variable_name' => 'max_allowed_packet', 'Value' => '1048576']);
		$this->db->expects($this->once())->method('executeQuery')->willReturn($result);

		$handler = $this->makeHandler();
		$objects = array_fill(0, 10, ['payload' => str_repeat('x', 1990)]);

		// 1048576 * 0.3 / ~2004 bytes per object = 156.
		self::assertSame(156, $this->chunkSize($handler, $objects));
		self::assertSame(156, $this->chunkSize($handler, $objects), 'a second write asks the database nothing');
	}

	public function testOffMysqlNothingIsAskedAndTheDefaultApplies(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_POSTGRES);
		$this->db->expects($this->never())->method('executeQuery');

		$objects = array_fill(0, 10, ['payload' => str_repeat('x', 1990)]);

		// 16 MB default, 30% buffer (not above 16 MB): capped at 500.
		self::assertSame(500, $this->chunkSize($this->makeHandler(), $objects));
	}
}
