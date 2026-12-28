<?php

/**
 * Tests for StatisticsEntityCache.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The registers and schemas of a statistics walk are read once per request.
 */
final class StatisticsEntityCacheTest extends TestCase {

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemas;

	/**
	 * Fresh mappers for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->schemas   = $this->createMock(SchemaMapper::class);
	}//end setUp()

	/**
	 * A register and a schema are each read once, however often they are asked for.
	 *
	 * @return void
	 */
	public function testEachEntityIsReadOnce(): void {
		$register = new Register();
		$schema   = new Schema();
		$this->registers->expects($this->once())->method('find')->with(3, false, false)->willReturn($register);
		$this->schemas->expects($this->once())->method('find')->willReturn($schema);
		$cache = $this->cache();

		$this->assertSame($register, $cache->register(registerId: 3));
		$this->assertSame($register, $cache->register(registerId: 3));
		$this->assertSame($schema, $cache->schema(schemaId: 9));
		$this->assertSame($schema, $cache->schema(schemaId: 9));
	}//end testEachEntityIsReadOnce()

	/**
	 * Preloading reads the missing registers in one query and the schemas in one, and the walk then reads none.
	 *
	 * @return void
	 */
	public function testPreloadReadsInBulkAndTheWalkReusesIt(): void {
		$one = new Register();
		$two = new Register();
		$this->registers->expects($this->once())->method('findMultipleOptimized')->with([1, 2])->willReturn([1 => $one, 2 => $two]);
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->once())->method('preloadUnfiltered')->with([7, 8]);
		$cache = $this->cache();

		$cache->preload(pairs: [['registerId' => '1', 'schemaId' => '7'], ['registerId' => 2, 'schemaId' => 8], ['registerId' => 2, 'schemaId' => 7]]);

		$this->assertSame($one, $cache->register(registerId: 1));
		$this->assertSame($two, $cache->register(registerId: 2));
	}//end testPreloadReadsInBulkAndTheWalkReusesIt()

	/**
	 * One missing register is not worth a bulk read, and a failed bulk read leaves each to its own read.
	 *
	 * @return void
	 */
	public function testASingleOrFailedBulkReadFallsBackToSingleReads(): void {
		$this->registers->expects($this->once())->method('findMultipleOptimized')->willThrowException(new RuntimeException('down'));
		$this->registers->expects($this->once())->method('find')->willReturn(new Register());
		$this->schemas->method('preloadUnfiltered')->willThrowException(new RuntimeException('down'));
		$cache = $this->cache();

		$cache->preload(pairs: [['registerId' => 5, 'schemaId' => 1]]);
		$cache->preload(pairs: [['registerId' => 5, 'schemaId' => 1], ['registerId' => 6, 'schemaId' => 1]]);

		$this->assertInstanceOf(Register::class, $cache->register(registerId: 5));
	}//end testASingleOrFailedBulkReadFallsBackToSingleReads()

	/**
	 * The cache over the test's mappers.
	 *
	 * @return StatisticsEntityCache The cache.
	 */
	private function cache(): StatisticsEntityCache {
		return new StatisticsEntityCache(
			catalog: new SchemaCatalog(registers: $this->registers, schemas: $this->schemas, tables: $this->createMock(MagicMapperInterface::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end cache()
}//end class
