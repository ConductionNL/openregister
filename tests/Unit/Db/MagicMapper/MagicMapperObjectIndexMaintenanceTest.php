<?php

/**
 * Every row write on a magic table reaches the object index.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Kernel\Contracts\DateTimeNormalizerInterface;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class MagicMapperObjectIndexMaintenanceTest extends TestCase {

	private ObjectIndexMapper&MockObject $index;

	/**
	 * What the next executeStatement() answers.
	 */
	private int $changed = 1;

	/**
	 * A mapper whose database accepts every statement and whose index is a double.
	 *
	 * @return MagicMapper
	 */
	private function mapper(): MagicMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->method('lastInsertId')->willReturn(11);
		$db->method('getQueryBuilder')->willReturnCallback(function (): IQueryBuilder {
			$expr = $this->createMock(IExpressionBuilder::class);
			$qb   = $this->createMock(IQueryBuilder::class);
			$qb->method('expr')->willReturn($expr);
			$qb->method('createNamedParameter')->willReturn(':p');
			foreach (['insert', 'update', 'delete', 'set', 'setValue', 'where', 'andWhere'] as $method) {
				$qb->method($method)->willReturnSelf();
			}

			$qb->method('executeStatement')->willReturnCallback(fn (): int => $this->changed);
			return $qb;
		});

		$this->index = $this->createMock(ObjectIndexMapper::class);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(fn (string $key, $default = null) => ($key === 'dbtableprefix' ? 'oc_' : $default));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => match ($id) {
			ObjectIndexMapper::class => $this->index,
			DateTimeNormalizerInterface::class => $this->createMock(DateTimeNormalizer::class),
			\OCA\OpenRegister\Service\ConditionMatcher::class => $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class),
			\OCA\OpenRegister\Kernel\Contracts\SchemaTypeConverterInterface::class => $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class),
			default => null,
		});

		return new MagicMapper(
			$db,
			new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $container),
			new MagicMapperIdentity($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(IUserManager::class)),
			new MagicMapperRuntime($config, $this->createMock(IAppConfig::class), $this->createMock(IEventDispatcher::class), $this->createMock(LoggerInterface::class))
		);
	}//end mapper()

	/**
	 * Call a private method of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $method The method.
	 * @param array       $args   Named arguments.
	 *
	 * @return mixed
	 */
	private function call(MagicMapper $mapper, string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(MagicMapper::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($mapper, $args);
	}//end call()

	public function testAnInsertedRowIsRecorded(): void {
		$mapper = $this->mapper();
		$row = ['_uuid' => 'u-1', '_slug' => 's', '_uri' => 'https://x'];
		$this->index->expects($this->once())->method('record')->with('openregister_table_1_2', $row);

		$this->assertSame(11, $this->call($mapper, 'insertObjectInRegisterSchemaTable', ['data' => $row, 'tableName' => 'openregister_table_1_2']));
	}//end testAnInsertedRowIsRecorded()

	public function testAnUpdatedRowIsRecordedUnderItsUuid(): void {
		$mapper = $this->mapper();
		$write = new MagicRowWrite(objectData: [], register: new Register(), schema: new Schema(), tableName: 'openregister_table_1_2');
		$write->uuid = 'u-2';
		$write->row  = ['_slug' => 'new-slug'];
		$this->index->expects($this->once())->method('record')->with('openregister_table_1_2', ['_slug' => 'new-slug', '_uuid' => 'u-2']);

		$this->call($mapper, 'updateObjectInRegisterSchemaTable', ['write' => $write]);
	}//end testAnUpdatedRowIsRecordedUnderItsUuid()

	public function testAnUpdateThatChangedNothingIsNotRecorded(): void {
		$mapper = $this->mapper();
		$this->changed = 0;
		$write = new MagicRowWrite(objectData: [], register: new Register(), schema: new Schema(), tableName: 'openregister_table_1_2');
		$write->uuid = 'u-3';
		$this->index->expects($this->never())->method('record');

		$this->call($mapper, 'updateObjectInRegisterSchemaTable', ['write' => $write]);
	}//end testAnUpdateThatChangedNothingIsNotRecorded()

	public function testAHardDeletedRowIsForgotten(): void {
		$mapper = $this->mapper();
		$target = new MagicTableTarget(register: new Register(), schema: new Schema());
		$target->tableName = 'openregister_table_1_2';
		$this->index->expects($this->once())->method('forget')->with('openregister_table_1_2', ['u-4']);

		$this->call($mapper, 'hardDeleteRow', ['target' => $target, 'uuid' => 'u-4']);
	}//end testAHardDeletedRowIsForgotten()
}//end class
