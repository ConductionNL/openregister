<?php

/**
 * Direct calls of MagicMapper::findLinkedTo, which no test called by name.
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
use OCA\OpenRegister\Db\MagicMapper\LinkedEntityRef;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;
use stdClass;

/**
 * A linked-entity read looks for the schema's table among the magic tables first.
 */
final class MagicMapperLinkedToDirectTest extends TestCase {

	/**
	 * A mapper over the given connection and logger.
	 *
	 * @param IDBConnection   $db     The connection.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return MagicMapper
	 */
	private function mapper(IDBConnection $db, LoggerInterface $logger): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['getTableNameForRegisterSchema'])
			->getMock();

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		foreach (['db' => $db, 'logger' => $logger, 'config' => $config] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * Schema 7.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);

		return $schema;
	}//end schema()

	public function testALinkedReadForASchemaWithoutATableFindsNothing(): void {
		// Arguments are captured, not matched: the listing catches every Exception, a failed match included.
		$executed  = [];
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			function ($params) use (&$executed): IResult {
				$executed[] = $params;
				return $this->createMock(IResult::class);
			}
		);
		$statement->method('fetch')->willReturnOnConsecutiveCalls(
			['table_name' => 'oc_openregister_table_3_9'],
			['table_name' => 'oc_openregister_table_3_17'],
			false
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new stdClass());
		// Only the table listing is prepared: no relation query runs.
		$db->expects($this->once())->method('prepare')->willReturn($statement);

		$found = $this->mapper($db, new NullLogger())->findLinkedTo($this->schema(), new LinkedEntityRef(columnName: 'contact', entityId: 'c-1'));

		$this->assertSame([], $found);
		$this->assertSame([['oc_openregister_table_%']], $executed);
	}//end testALinkedReadForASchemaWithoutATableFindsNothing()

	public function testALinkedReadWhoseTableListingFailsLogsAndFindsNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willThrowException(new RuntimeException('connection lost'));
		$db->expects($this->never())->method('prepare');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('Failed to get magic mapper tables'),
			$this->callback(static fn (array $context): bool => $context['error'] === 'connection lost')
		);

		$found = $this->mapper($db, $logger)->findLinkedTo($this->schema(), new LinkedEntityRef(columnName: 'contact', entityId: 'c-1'));

		$this->assertSame([], $found);
	}//end testALinkedReadWhoseTableListingFailsLogsAndFindsNothing()
}//end class
