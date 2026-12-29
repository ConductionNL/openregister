<?php

/**
 * RetentionSourceCatalogueTest: the retention source catalogue keeps its own contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\Archival\RetentionScanStores;
use OCA\OpenRegister\Service\Archival\RetentionSourceCatalogue;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Lists the legacy table and every magic table that holds retention, falling back to every table when the probe fails.
 */
#[CoversClass(RetentionSourceCatalogue::class)]
final class RetentionSourceCatalogueTest extends TestCase {

	/**
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection $db;

	/**
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface $registers;

	/**
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface $tables;

	/**
	 * Builds the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db        = $this->createMock(IDBConnection::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->tables    = $this->createMock(MagicMapperInterface::class);
	}//end setUp()

	/**
	 * Builds the catalogue over the mocks.
	 *
	 * @return RetentionSourceCatalogue The catalogue.
	 */
	private function catalogue(): RetentionSourceCatalogue {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($this->registers);
		$catalog->method('schemas')->willReturn($this->schemas);
		$catalog->method('tables')->willReturn($this->tables);

		return new RetentionSourceCatalogue(
			new RetentionScanStores($this->db, $catalog, $this->createMock(ObjectReaderInterface::class)),
			$this->createMock(LoggerInterface::class)
		);
	}//end catalogue()

	/**
	 * Serves one register holding the given schema ids, each with a table named after its id.
	 *
	 * @param list<int> $schemaIds The schema ids.
	 *
	 * @return void
	 */
	private function serveRegister(array $schemaIds): void {
		$register = new Register();
		$register->setSchemas($schemaIds);
		$this->registers->method('findAll')->willReturn([$register]);
		$this->schemas->method('find')->willReturnCallback(static fn (int $id): Schema => new Schema());
		$this->tables->method('existsTableForRegisterSchema')->willReturn(true);
		$counter = 0;
		$this->tables->method('getTableNameForRegisterSchema')->willReturnCallback(
			static function () use (&$counter): string {
				$counter++;
				return 'oc_or_t'.$counter;
			}
		);
	}//end serveRegister()

	/**
	 * With no register the legacy table is the only source and it is read whole.
	 *
	 * @return void
	 */
	public function testTheLegacyTableIsAlwaysTheFirstSource(): void {
		$this->registers->method('findAll')->willReturn([]);

		$sources = $this->catalogue()->sources();

		self::assertCount(1, $sources);
		self::assertSame('openregister_objects', $sources[0]['table']);
		self::assertTrue($sources[0]['legacy']);
		self::assertSame('retention', $sources[0]['retentionColumn']);
	}//end testTheLegacyTableIsAlwaysTheFirstSource()

	/**
	 * A register that cannot be listed leaves the legacy table alone.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterListLeavesOnlyTheLegacyTable(): void {
		$this->registers->method('findAll')->willThrowException(new Exception('db down'));

		self::assertCount(1, $this->catalogue()->sources());
	}//end testAnUnreadableRegisterListLeavesOnlyTheLegacyTable()

	/**
	 * One magic table is listed without probing and carries the magic columns.
	 *
	 * @return void
	 */
	public function testASingleMagicTableIsListedWithoutAProbe(): void {
		$this->serveRegister([7]);
		$this->db->expects(self::never())->method('prepare');

		$sources = $this->catalogue()->sources();

		self::assertCount(2, $sources);
		self::assertFalse($sources[1]['legacy']);
		self::assertSame('_id', $sources[1]['idColumn']);
		self::assertSame('_retention', $sources[1]['retentionColumn']);
	}//end testASingleMagicTableIsListedWithoutAProbe()

	/**
	 * Of several magic tables only those the probe finds retention in are kept.
	 *
	 * @return void
	 */
	public function testOnlyTablesHoldingRetentionSurviveTheProbe(): void {
		$this->serveRegister([1, 2, 3]);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('getColumnName')->willReturnArgument(0);
		$qb->method('getTableName')->willReturnArgument(0);
		$this->db->method('getQueryBuilder')->willReturn($qb);
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('fetch')->willReturnOnConsecutiveCalls(['probe_index' => '1'], false);
		$this->db->method('prepare')->willReturn($statement);

		$sources = $this->catalogue()->sources();

		self::assertSame(['openregister_objects', 'oc_or_t2'], array_column($sources, 'table'));
	}//end testOnlyTablesHoldingRetentionSurviveTheProbe()

	/**
	 * A probe that fails scans every table.
	 *
	 * @return void
	 */
	public function testAFailingProbeKeepsEveryTable(): void {
		$this->serveRegister([1, 2]);
		$this->db->method('getQueryBuilder')->willThrowException(new Exception('no probe'));

		self::assertSame(
			['openregister_objects', 'oc_or_t1', 'oc_or_t2'],
			array_column($this->catalogue()->sources(), 'table')
		);
	}//end testAFailingProbeKeepsEveryTable()
}//end class
