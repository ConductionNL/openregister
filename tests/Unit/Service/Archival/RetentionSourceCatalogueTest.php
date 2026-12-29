<?php

/**
 * The RetentionSourceCatalogue's own contract: which tables a retention scan has to read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\RetentionScanStores;
use OCA\OpenRegister\Service\Archival\RetentionSourceCatalogue;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(RetentionSourceCatalogue::class)]
#[UsesClass(RetentionScanStores::class)]
#[UsesClass(SchemaCatalog::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RetentionSourceCatalogueTest extends TestCase {
	/**
	 * Tables that hold a retention row according to the probe; null means every table does.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $holding = null;
	private bool $probeFails = false;
	private bool $distinctTables = false;
	private int $probes = 0;

	/**
	 * Log lines as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	private function catalogue(?array $registers): RetentionSourceCatalogue {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function (): IQueryBuilder {
			$qb = $this->createMock(IQueryBuilder::class);
			$qb->method('getColumnName')->willReturnArgument(0);
			$qb->method('getTableName')->willReturnArgument(0);

			return $qb;
		});
		$db->method('prepare')->willReturnCallback(function (string $sql): IPreparedStatement {
			$this->probes++;
			if ($this->probeFails === true) {
				throw new Exception('probe not supported');
			}

			$rows = [];
			preg_match_all('/SELECT (\\d+) AS probe_index FROM \\(SELECT 1 AS held FROM (\\S+) /', $sql, $arms, PREG_SET_ORDER);
			foreach ($arms as [, $index, $table]) {
				if ($this->holding === null || in_array($table, $this->holding, true) === true) {
					$rows[] = ['probe_index' => $index];
				}
			}

			$rows[] = false;
			$stmt = $this->createMock(IPreparedStatement::class);
			$stmt->method('fetch')->willReturnOnConsecutiveCalls(...$rows);

			return $stmt;
		});

		$registerMapper = $this->createMock(RegisterMapperInterface::class);
		if ($registers === null) {
			$registerMapper->method('findAll')->willThrowException(new Exception('registers down'));
		} else {
			$registerMapper->method('findAll')->willReturn($registers);
		}

		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->method('find')->willReturnCallback(static function ($id): Schema {
			if ((int)$id === 99) {
				throw new Exception('schema 99 gone');
			}

			$schema = new Schema();
			$schema->setId((int)$id);

			return $schema;
		});

		$tables = $this->createMock(MagicMapperInterface::class);
		$tables->method('existsTableForRegisterSchema')->willReturnCallback(static fn (Register $r, Schema $s): bool => $s->getId() !== 3);
		$tables->method('getTableNameForRegisterSchema')->willReturnCallback(fn (Register $r, Schema $s): string => 'magic_' . ($this->distinctTables ? $s->getId() : min($s->getId(), 4)));

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(function ($message) use ($level): void {
				$this->logged[] = [$level, (string)$message];
			});
		}

		return new RetentionSourceCatalogue(
			stores: new RetentionScanStores(
				db: $db,
				catalog: new SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $tables),
				objects: $this->createMock(ObjectReaderInterface::class)
			),
			logger: $logger
		);
	}//end catalogue()

	private static function register(int $id, array $schemas): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSchemas($schemas);

		return $register;
	}//end register()

	private static function tables(array $sources): array {
		return array_map(static fn (array $source): string => $source['table'], $sources);
	}//end tables()

	public function testTheLegacyBlobTableIsAlwaysFirstAndAloneWhenThereAreNoRegisters(): void {
		$sources = $this->catalogue([])->sources();

		$this->assertSame(['openregister_objects'], self::tables($sources));
		$this->assertTrue($sources[0]['legacy']);
		$this->assertSame('retention', $sources[0]['retentionColumn']);
	}//end testTheLegacyBlobTableIsAlwaysFirstAndAloneWhenThereAreNoRegisters()

	public function testAMagicTableIsDescribedByItsOwnIdAndRetentionColumns(): void {
		$sources = $this->catalogue([self::register(1, [1])])->sources();

		$this->assertSame(['openregister_objects', 'magic_1'], self::tables($sources));
		$this->assertFalse($sources[1]['legacy']);
		$this->assertSame('_id', $sources[1]['idColumn']);
		$this->assertSame('_retention', $sources[1]['retentionColumn']);
		$this->assertSame(0, $this->probes, 'A single magic table needs no probe.');
	}//end testAMagicTableIsDescribedByItsOwnIdAndRetentionColumns()

	public function testTheFirstPairNamingATableIsTheOneScannedAndAnUnmaterialisedPairIsLeftOut(): void {
		$this->holding = null;
		$sources = $this->catalogue([self::register(1, [4, 5, 3, 2])])->sources();

		$this->assertSame(['openregister_objects', 'magic_4', 'magic_2'], self::tables($sources), '4 and 5 share one table; 3 has none.');
	}//end testTheFirstPairNamingATableIsTheOneScannedAndAnUnmaterialisedPairIsLeftOut()

	public function testASchemaThatCannotBeReadSkipsOnlyItsOwnPairAndSaysSo(): void {
		$sources = $this->catalogue([self::register(8, [99, 1])])->sources();

		$this->assertSame(['openregister_objects', 'magic_1'], self::tables($sources));
		$this->assertSame('warning', $this->logged[0][0]);
		$this->assertStringContainsString('Skipping register #8 schema #99', $this->logged[0][1]);
	}//end testASchemaThatCannotBeReadSkipsOnlyItsOwnPairAndSaysSo()

	public function testTheProbeLeavesOutTablesThatHoldNoRetentionRow(): void {
		$this->holding = ['magic_2'];
		$sources = $this->catalogue([self::register(1, [1, 2])])->sources();

		$this->assertSame(['openregister_objects', 'magic_2'], self::tables($sources));
		$this->assertSame(1, $this->probes);
	}//end testTheProbeLeavesOutTablesThatHoldNoRetentionRow()

	public function testAFailingProbeFallsBackToEveryTableAndSaysSoAtDebugLevel(): void {
		$this->probeFails = true;
		$sources = $this->catalogue([self::register(1, [1, 2])])->sources();

		$this->assertSame(['openregister_objects', 'magic_1', 'magic_2'], self::tables($sources));
		$this->assertSame('debug', $this->logged[0][0]);
		$this->assertStringContainsString('Retention probe failed, scanning every table', $this->logged[0][1]);
	}//end testAFailingProbeFallsBackToEveryTableAndSaysSoAtDebugLevel()

	public function testRegistersThatCannotBeEnumeratedLeaveOnlyTheLegacyTableAndWarn(): void {
		$sources = $this->catalogue(null)->sources();

		$this->assertSame(['openregister_objects'], self::tables($sources));
		$this->assertSame('warning', $this->logged[0][0]);
		$this->assertStringContainsString('Could not enumerate registers', $this->logged[0][1]);
	}//end testRegistersThatCannotBeEnumeratedLeaveOnlyTheLegacyTableAndWarn()

	public function testTablesAreProbedInChunksOfFifty(): void {
		$this->distinctTables = true;
		$this->holding        = ['magic_7', 'magic_58'];

		$sources = $this->catalogue([self::register(1, range(1, 60))])->sources();

		$this->assertSame(2, $this->probes, 'Sixty tables are probed as 50 + 10.');
		$this->assertSame(['openregister_objects', 'magic_7', 'magic_58'], self::tables($sources), 'Holders from both chunks are kept, in scan order.');
	}//end testTablesAreProbedInChunksOfFifty()
}//end class
