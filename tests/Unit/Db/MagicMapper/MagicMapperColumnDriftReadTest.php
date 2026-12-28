<?php

/**
 * A list or count of a magic table that lacks a schema column syncs the table and answers.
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
 * @spec openspec/changes/archive/2026-12-05-a-read-repairs-a-missing-column/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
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

/**
 * Live on MariaDB: dossiq's caseType table kept 'catalog' after the schema renamed it to
 * 'catalogus', and GET /api/objects/dossiq/caseType?_search=x answered 500 'Unknown column'.
 */
class MagicMapperColumnDriftReadTest extends TestCase {

	/**
	 * How often the handler was asked.
	 *
	 * @var int
	 */
	private int $asked = 0;

	/**
	 * A mapper whose handler first fails with $first, then answers $answer; sync is counted.
	 *
	 * @param DbException $first  The first failure.
	 * @param mixed       $answer The answer after it.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(DbException $first, mixed $answer): MagicMapper&MockObject {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['existsTableForRegisterSchema', 'getTableNameForRegisterSchema', 'syncTableForRegisterSchema'])
			->getMock();
		$mapper->method('existsTableForRegisterSchema')->willReturn(true);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_27_42');
		$handler = $this->createMock(MagicSearchHandler::class);
		$handler->method('searchTable')->willReturnCallback(
			function () use ($first, $answer): mixed {
				$this->asked++;
				if ($this->asked === 1) {
					throw $first;
				}

				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);
		// The column-type lookup runs before the search; its catalogue query fails here and answers no columns.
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
		(new ReflectionProperty(MagicMapper::class, 'searchHandler'))->setValue($mapper, $handler);

		return $mapper;
	}//end mapper()

	/**
	 * A database failure with a given reason.
	 *
	 * @param int $reason The reason.
	 *
	 * @return DbException
	 */
	private function failure(int $reason): DbException {
		return new class ("Unknown column 't.catalogus' in 'WHERE'", $reason) extends DbException {
			public function __construct(string $message, private readonly int $reasonCode) {
				parent::__construct($message);
			}

			public function getReason(): ?int {
				return $this->reasonCode;
			}
		};
	}//end failure()

	/**
	 * Register 27 and schema 42.
	 *
	 * @return array{0: Register, 1: Schema}
	 */
	private function table(): array {
		$register = new Register();
		$register->setId(27);
		$schema = new Schema();
		$schema->setId(42);

		return [$register, $schema];
	}//end table()

	public function testASearchMissingAColumnSyncsTheTableAndAnswers(): void {
		[$register, $schema] = $this->table();
		$mapper = $this->mapper(first: $this->failure(DbException::REASON_INVALID_FIELD_NAME), answer: ['row']);
		$mapper->expects($this->once())->method('syncTableForRegisterSchema')->with($register, $schema)->willReturn(['success' => true]);

		$result = $mapper->searchObjectsInRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), ['_search' => 'x']);

		$this->assertSame(['row'], $result);
		$this->assertSame(2, $this->asked);
	}//end testASearchMissingAColumnSyncsTheTableAndAnswers()

	public function testASearchTheHandlerAnswersWithACountGivesNoRows(): void {
		[$register, $schema] = $this->table();
		$mapper = $this->mapper(first: $this->failure(DbException::REASON_INVALID_FIELD_NAME), answer: 4);
		$mapper->expects($this->once())->method('syncTableForRegisterSchema')->willReturn(['success' => true]);

		$result = $mapper->searchObjectsInRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), ['_count' => true]);

		$this->assertSame([], $result);
		$this->assertSame(2, $this->asked);
	}//end testASearchTheHandlerAnswersWithACountGivesNoRows()

	public function testACountMissingAColumnSyncsTheTableAndCounts(): void {
		[$register, $schema] = $this->table();
		$mapper = $this->mapper(first: $this->failure(DbException::REASON_INVALID_FIELD_NAME), answer: 3);
		$mapper->expects($this->once())->method('syncTableForRegisterSchema')->with($register, $schema)->willReturn(['success' => true]);

		$this->assertSame(3, $mapper->countObjectsInRegisterSchemaTable(['_search' => 'x'], $register, $schema));
	}//end testACountMissingAColumnSyncsTheTableAndCounts()

	public function testACountOrFailMissingAColumnSyncsTheTableAndCounts(): void {
		[$register, $schema] = $this->table();
		$mapper = $this->mapper(first: $this->failure(DbException::REASON_INVALID_FIELD_NAME), answer: 5);
		$mapper->expects($this->once())->method('syncTableForRegisterSchema')->willReturn(['success' => true]);

		$this->assertSame(5, $mapper->countObjectsOrFail([], $register, $schema));
	}//end testACountOrFailMissingAColumnSyncsTheTableAndCounts()

	public function testAnyOtherFailureStillFailsTheSearchWithoutASync(): void {
		[$register, $schema] = $this->table();
		$mapper = $this->mapper(first: $this->failure(DbException::REASON_SYNTAX_ERROR), answer: ['row']);
		$mapper->expects($this->never())->method('syncTableForRegisterSchema');

		// A search term keeps the read on the list path: a plain list runs as a query plan (task C.2).
		$this->expectException(DbException::class);
		$mapper->searchObjectsInRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), ['_search' => 'x']);
	}//end testAnyOtherFailureStillFailsTheSearchWithoutASync()

	public function testARepairThatDoesNotHelpFailsTheReadWithoutASecondRepair(): void {
		[$register, $schema] = $this->table();
		$still  = $this->failure(DbException::REASON_INVALID_FIELD_NAME);
		$mapper = $this->mapper(first: $this->failure(DbException::REASON_INVALID_FIELD_NAME), answer: $still);
		$mapper->expects($this->once())->method('syncTableForRegisterSchema')->willReturn(['success' => true]);

		try {
			$mapper->searchObjectsInRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), ['_search' => 'x']);
			$this->fail('a read that still fails after the sync must throw');
		} catch (DbException $e) {
			$this->assertSame($still, $e);
		}

		$this->assertSame(2, $this->asked, 'the read is tried once more after the sync, never a third time');
	}//end testARepairThatDoesNotHelpFailsTheReadWithoutASecondRepair()
}//end class
