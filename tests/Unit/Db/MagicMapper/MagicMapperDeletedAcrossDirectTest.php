<?php

/**
 * Direct calls of MagicMapper::findDeletedAcross, which no test called by name.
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

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use stdClass;

/**
 * The deleted-objects scan reads no table the filter leaves out.
 */
final class MagicMapperDeletedAcrossDirectTest extends TestCase {

	/**
	 * A mapper whose catalogue lists the given table names; no table may be queried.
	 *
	 * @param string[] $tableNames Full table names the catalogue answers.
	 * @param array    $executed   Collects the listing's parameters.
	 *
	 * @return MagicMapper
	 */
	private function mapper(array $tableNames, array &$executed): MagicMapper {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn(array_map(static fn (string $name): array => ['table_name' => $name], $tableNames));

		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			static function ($params) use (&$executed, $result): IResult {
				$executed[] = $params;
				return $result;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new stdClass());
		$db->expects($this->once())->method('prepare')->willReturn($statement);
		$db->expects($this->never())->method('getQueryBuilder');

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['getTableNameForRegisterSchema'])
			->getMock();
		foreach (['db' => $db, 'logger' => new NullLogger(), 'config' => $config] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	public function testNoTableOutsideTheFilterIsReadAndNothingIsFound(): void {
		$executed = [];
		$mapper   = $this->mapper(['oc_openregister_table_3_7', 'oc_openregister_table_4_7', 'oc_openregister_tables_meta'], $executed);

		$found = $mapper->findDeletedAcross(new ListQuery(limit: 10, offset: 0), false, false, new DeletedFilter(registerId: 5));

		$this->assertSame([], $found);
		$this->assertSame([['oc_openregister_table_%']], $executed);
	}//end testNoTableOutsideTheFilterIsReadAndNothingIsFound()

	public function testWithoutMagicTablesNothingIsFound(): void {
		$executed = [];

		$this->assertSame([], $this->mapper([], $executed)->findDeletedAcross(new ListQuery()));
		$this->assertCount(1, $executed);
	}//end testWithoutMagicTablesNothingIsFound()
}//end class
