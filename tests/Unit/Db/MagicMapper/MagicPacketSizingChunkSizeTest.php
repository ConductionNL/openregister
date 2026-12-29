<?php

/**
 * Unit tests for MagicPacketSizing::chunkSize.
 *
 * Pins how many objects a bulk insert packs per statement: the default for no
 * objects, the bounds of 5 and 500, the average of the first ten objects, and
 * the packet limit read once from MySQL or assumed (16 MB) elsewhere and on a
 * failed read. The per-size buffer itself is pinned by MagicBulkHandlerPacketBufferTest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the chunk size of a bulk insert.
 */
final class MagicPacketSizingChunkSizeTest extends TestCase {

	/**
	 * Objects whose JSON is exactly $length bytes.
	 *
	 * @param int $count  How many.
	 * @param int $length The JSON length of each.
	 *
	 * @return list<array<string,string>>
	 */
	private static function objects(int $count, int $length): array {
		return array_fill(start_index: 0, count: $count, value: ['d' => str_repeat(string: 'x', times: ($length - 8))]);
	}//end objects()

	/**
	 * Sizing over a connection of the given platform.
	 *
	 * @param IDBConnection&MockObject $db The connection.
	 *
	 * @return MagicPacketSizing
	 */
	private function sizing(IDBConnection&MockObject $db): MagicPacketSizing {
		return new MagicPacketSizing(
			sql: new MagicTableSql(
				db: $db,
				config: $this->createMock(originalClassName: IConfig::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			)
		);
	}//end sizing()

	/**
	 * A connection to a database that is not MySQL; it is never asked for the packet limit.
	 *
	 * @return IDBConnection&MockObject
	 */
	private function postgres(): IDBConnection&MockObject {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_POSTGRES);
		$db->expects($this->never())->method('executeQuery');

		return $db;
	}//end postgres()

	/**
	 * No objects packs the default of 50.
	 *
	 * @return void
	 */
	public function testNoObjectsGiveTheDefault(): void {
		$this->assertSame(expected: 50, actual: $this->sizing(db: $this->postgres())->chunkSize(objects: []));
	}//end testNoObjectsGiveTheDefault()

	/**
	 * Off MySQL the limit is 16 MB with a 0.3 buffer: 20,000-byte objects pack 251 per chunk.
	 *
	 * @return void
	 */
	public function testOffMysqlTheDefaultLimitIsUsed(): void {
		$this->assertSame(expected: 251, actual: $this->sizing(db: $this->postgres())->chunkSize(objects: self::objects(count: 3, length: 20000)));
	}//end testOffMysqlTheDefaultLimitIsUsed()

	/**
	 * Small objects are capped at 500 per chunk.
	 *
	 * @return void
	 */
	public function testSmallObjectsAreCappedAt500(): void {
		$this->assertSame(expected: 500, actual: $this->sizing(db: $this->postgres())->chunkSize(objects: self::objects(count: 2, length: 100)));
	}//end testSmallObjectsAreCappedAt500()

	/**
	 * Huge objects still pack at least 5 per chunk.
	 *
	 * @return void
	 */
	public function testHugeObjectsPackAtLeastFive(): void {
		$this->assertSame(expected: 5, actual: $this->sizing(db: $this->postgres())->chunkSize(objects: self::objects(count: 1, length: 3000000)));
	}//end testHugeObjectsPackAtLeastFive()

	/**
	 * Only the first ten objects are sampled for the average size.
	 *
	 * @return void
	 */
	public function testOnlyTheFirstTenObjectsAreSampled(): void {
		$objects   = self::objects(count: 10, length: 20000);
		$objects[] = ['d' => str_repeat(string: 'x', times: 5000000)];

		$this->assertSame(expected: 251, actual: $this->sizing(db: $this->postgres())->chunkSize(objects: $objects));
	}//end testOnlyTheFirstTenObjectsAreSampled()

	/**
	 * On MySQL the limit is read once and its buffer applies: 64 MB + 1 with 0.6 packs 402 objects of 100,000 bytes.
	 *
	 * @return void
	 */
	public function testOnMysqlTheLimitIsReadOnce(): void {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturn(['Variable_name' => 'max_allowed_packet', 'Value' => '67108865']);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		$db->expects($this->once())->method('executeQuery')
			->with("SHOW VARIABLES LIKE 'max_allowed_packet'")
			->willReturn($result);

		$sizing = $this->sizing(db: $db);
		$this->assertSame(expected: 402, actual: $sizing->chunkSize(objects: self::objects(count: 4, length: 100000)));
		$this->assertSame(expected: 402, actual: $sizing->chunkSize(objects: self::objects(count: 4, length: 100000)));
	}//end testOnMysqlTheLimitIsReadOnce()

	/**
	 * A failed or empty read on MySQL falls back to the 16 MB default.
	 *
	 * @param mixed $answer What the read gives: a row, false, or an exception.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('failedReads')]
	public function testAFailedMysqlReadFallsBackToTheDefault(mixed $answer): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
		if ($answer instanceof Exception) {
			$db->method('executeQuery')->willThrowException($answer);
		} else {
			$result = $this->createMock(originalClassName: IResult::class);
			$result->method('fetch')->willReturn($answer);
			$db->method('executeQuery')->willReturn($result);
		}

		$this->assertSame(expected: 251, actual: $this->sizing(db: $db)->chunkSize(objects: self::objects(count: 3, length: 20000)));
	}//end testAFailedMysqlReadFallsBackToTheDefault()

	/**
	 * Reads that give no usable packet limit.
	 *
	 * @return array<string,array{mixed}>
	 */
	public static function failedReads(): array {
		return [
			'the query fails' => [new Exception('denied')],
			'no row'          => [false],
			'no value'        => [['Variable_name' => 'max_allowed_packet']],
		];
	}//end failedReads()
}//end class
