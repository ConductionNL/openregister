<?php

/**
 * Which catalogue rows MagicMapper counts as live magic tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * LoadLiveMagicTables over a doubled MySQL-style catalogue and doubled register/schema id lists.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
class MagicMapperLiveTableListingTest extends TestCase {

	/**
	 * Live tables of a mapper whose catalogue answers the given rows.
	 *
	 * @param array<int, array<string, mixed>> $rows        Catalogue rows.
	 * @param int[]                            $registerIds Existing register ids.
	 * @param int[]                            $schemaIds   Existing schema ids.
	 * @param string                           $pattern     Receives the LIKE pattern the catalogue was asked.
	 *
	 * @return array<string, array<string, int>>
	 */
	private function live(array $rows, array $registerIds, array $schemaIds, ?string &$pattern=null): array {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->with('dbtableprefix', 'oc_')->willReturn('nc_');

		$catalogue = $this->createMock(IResult::class);
		$catalogue->method('fetchAll')->willReturn($rows);
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			static function (array $params) use ($catalogue, &$pattern): IResult {
				$pattern = $params[0];
				return $catalogue;
			}
		);

		$tables = [];
		$db     = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willThrowException(new \RuntimeException('no platform in a unit test'));
		$db->method('prepare')->willReturn($statement);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use (&$tables, $registerIds, $schemaIds): IQueryBuilder {
				$qb = $this->createMock(IQueryBuilder::class);
				$qb->method('select')->willReturnSelf();
				$qb->method('from')->willReturnCallback(
					static function (string $table) use ($qb, &$tables): IQueryBuilder {
						$tables[] = $table;
						return $qb;
					}
				);
				$qb->method('executeQuery')->willReturnCallback(
					function () use (&$tables, $registerIds, $schemaIds): IResult {
						$ids    = (end($tables) === 'openregister_registers') ? $registerIds : $schemaIds;
						$result = $this->createMock(IResult::class);
						$result->method('fetchAll')->willReturn(array_map('strval', $ids));
						return $result;
					}
				);
				return $qb;
			}
		);

		$mapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
		\Closure::bind(
			function () use ($config, $db): void {
				$this->config = $config;
				$this->db     = $db;
			},
			$mapper,
			MagicMapper::class
		)();

		return (new \ReflectionMethod(MagicMapper::class, 'loadLiveMagicTables'))->invoke($mapper);
	}//end live()

	public function testOnlyNamedTablesOfTheMagicPatternWithAnExistingRegisterAndSchemaAreLive(): void {
		$rows = [
			['table_name' => 'nc_openregister_table_1_7'],
			['TABLE_NAME' => 'nc_openregister_table_2_8'],
			// No name in either spelling.
			['table_schema' => 'nextcloud'],
			// Matches the LIKE pattern but is no register_schema pair.
			['table_name' => 'nc_openregister_table_1_7_backup'],
			['table_name' => 'nc_openregister_table_settings'],
			// Orphans: schema 9 and register 5 are gone.
			['table_name' => 'nc_openregister_table_1_9'],
			['table_name' => 'nc_openregister_table_5_7'],
		];

		$pattern = null;
		$live    = $this->live(rows: $rows, registerIds: [1, 2], schemaIds: [7, 8], pattern: $pattern);

		$this->assertSame('nc_openregister_table_%', $pattern);
		$this->assertSame(
			[
				'openregister_table_1_7' => ['registerId' => 1, 'schemaId' => 7],
				'openregister_table_2_8' => ['registerId' => 2, 'schemaId' => 8],
			],
			$live
		);
	}//end testOnlyNamedTablesOfTheMagicPatternWithAnExistingRegisterAndSchemaAreLive()

	public function testACatalogueOfOnlyUnusableRowsHasNoLiveTables(): void {
		$rows = [['table_schema' => 'nextcloud'], ['table_name' => 'nc_openregister_table_x_y']];

		$this->assertSame([], $this->live(rows: $rows, registerIds: [1], schemaIds: [7]));
	}//end testACatalogueOfOnlyUnusableRowsHasNoLiveTables()
}//end class
