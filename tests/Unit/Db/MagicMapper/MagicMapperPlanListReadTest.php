<?php

/**
 * A plain list read of one magic table runs through the query plan executor; anything else stays on the list path.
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
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\Exception as DbException;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

class MagicMapperPlanListReadTest extends TestCase {

	/**
	 * The search handler double.
	 *
	 * @var MagicSearchHandler&MockObject
	 */
	private MagicSearchHandler&MockObject $handler;

	/**
	 * A mapper on register 27, schema 42 whose table exists.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(): MagicMapper&MockObject {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['existsTableForRegisterSchema', 'getTableNameForRegisterSchema', 'executePlan'])
			->getMock();
		$mapper->method('existsTableForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_27_42');
		$this->handler = $this->createMock(MagicSearchHandler::class);
		// The column-type lookup runs before the read; its catalogue query fails here and answers no columns.
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');
		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->willThrowException(new \Exception('no catalogue in a unit test'));
		\Closure::bind(
			function () use ($config, $db): void {
				$this->config = $config;
				$this->db     = $db;
			},
			$mapper,
			MagicMapper::class
		)();
		(new ReflectionProperty(MagicMapper::class, 'logger'))->setValue($mapper, new NullLogger());
		(new ReflectionProperty(MagicMapper::class, 'searchHandler'))->setValue($mapper, $this->handler);

		return $mapper;
	}//end mapper()

	/**
	 * Register 27 and schema 42.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(27);
		$schema = new Schema();
		$schema->setId(42);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	public function testAPlainListRunsAsAOneScanPlanAndConvertsItsRows(): void {
		$mapper = $this->mapper();
		$rows   = [['_uuid' => 'u-1', '_id' => 1], ['_uuid' => 'u-2', '_id' => 2]];
		$object = new ObjectEntity();
		$mapper->expects($this->once())->method('executePlan')
			->with(
				$this->callback(
					static function (MagicQueryPlan $plan): bool {
						$scans = $plan->scans();
						return count($scans) === 1 && $scans[0]->register === '27' && $scans[0]->schema === '42'
							&& $plan->root->limit === 10 && $plan->root->offset === 20;
					}
				)
			)
			->willReturn($rows);
		$this->handler->expects($this->never())->method('searchTable');
		$this->handler->expects($this->once())->method('objectsFromPlanRows')
			->with($rows, $this->callback(static fn (TableSearch $search): bool => $search->tableName === 'openregister_table_27_42'))
			->willReturn([$object]);

		$result = $mapper->searchObjectsInRegisterSchemaTable($this->table(), ['_limit' => 10, '_offset' => 20, '_rbac' => true, '_multitenancy' => true]);

		$this->assertSame([$object], $result);
	}//end testAPlainListRunsAsAOneScanPlanAndConvertsItsRows()

	public function testAFilteredListStaysOnTheListPath(): void {
		$mapper = $this->mapper();
		$object = new ObjectEntity();
		$mapper->expects($this->never())->method('executePlan');
		$this->handler->expects($this->never())->method('objectsFromPlanRows');
		$this->handler->expects($this->once())->method('searchTable')->willReturn([$object]);

		$this->assertSame([$object], $mapper->searchObjectsInRegisterSchemaTable($this->table(), ['name' => 'Jan']));
	}//end testAFilteredListStaysOnTheListPath()

	public function testAPlanTheExecutorCannotRunFallsBackToTheListPath(): void {
		$mapper = $this->mapper();
		$object = new ObjectEntity();
		$mapper->expects($this->once())->method('executePlan')->willReturn(null);
		$this->handler->expects($this->never())->method('objectsFromPlanRows');
		$this->handler->expects($this->once())->method('searchTable')->willReturn([$object]);

		$this->assertSame([$object], $mapper->searchObjectsInRegisterSchemaTable($this->table(), []));
	}//end testAPlanTheExecutorCannotRunFallsBackToTheListPath()

	public function testAPlanTheComposerRefusesFallsBackToTheListPath(): void {
		$mapper = $this->mapper();
		$object = new ObjectEntity();
		$mapper->expects($this->once())->method('executePlan')->willThrowException(new InvalidPlan('refused'));
		$this->handler->expects($this->once())->method('searchTable')->willReturn([$object]);

		$this->assertSame([$object], $mapper->searchObjectsInRegisterSchemaTable($this->table(), []));
	}//end testAPlanTheComposerRefusesFallsBackToTheListPath()

	public function testAPlanTheDatabaseRefusesFallsBackToTheListPath(): void {
		$mapper = $this->mapper();
		$object = new ObjectEntity();
		$mapper->expects($this->once())->method('executePlan')->willThrowException(new DbException("Unknown column '_archived'"));
		$this->handler->expects($this->never())->method('objectsFromPlanRows');
		$this->handler->expects($this->once())->method('searchTable')->willReturn([$object]);

		$this->assertSame([$object], $mapper->searchObjectsInRegisterSchemaTable($this->table(), []));
	}//end testAPlanTheDatabaseRefusesFallsBackToTheListPath()

	public function testATableWithoutAnIdStaysOnTheListPath(): void {
		$mapper = $this->mapper();
		$table  = new RegisterSchema(register: new Register(), schema: new Schema());
		$mapper->expects($this->never())->method('executePlan');
		$this->handler->expects($this->once())->method('searchTable')->willReturn([]);

		$this->assertSame([], $mapper->searchObjectsInRegisterSchemaTable($table, []));
	}//end testATableWithoutAnIdStaysOnTheListPath()
}//end class
