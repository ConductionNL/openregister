<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MagicMapper::findInTable, which no test called by name, on an administrator's
 * read (no RBAC, no multitenancy, no rbac handler): the lookup matches the
 * identifier against id, uuid, slug and uri of the register+schema table, leaves
 * deleted rows out unless asked, and tells an absent object (no row, or no
 * table) apart from a lookup that failed. The query builder is a double; no
 * statement reaches a database.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectLookupFailedException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;

class MagicMapperFindInTableDirectTest extends TestCase {

	private const TABLE = 'openregister_table_3_7';

	/**
	 * The conditions the lookup built (the identifier's OR first), in order.
	 *
	 * @var list<string>
	 */
	private array $conditions = [];

	/**
	 * The table the lookup selected from.
	 *
	 * @var string|null
	 */
	private ?string $from = null;

	/**
	 * A mapper whose table exists and whose query fails with $failure, or answers no rows.
	 *
	 * @param \Throwable|null $failure What executing the query throws; null answers an empty result.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(?\Throwable $failure): MagicMapper&MockObject {
		$this->conditions = [];
		$this->from       = null;

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column): string => 'eq:' . $column);
		$expr->method('isNull')->willReturnCallback(static fn (string $column): string => 'isNull:' . $column);
		$composite = $this->createMock(ICompositeExpression::class);
		$expr->method('orX')->willReturnCallback(function (string ...$parts) use ($composite): ICompositeExpression {
			$this->conditions[] = 'or(' . implode(',', $parts) . ')';
			return $composite;
		});

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'addOrderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(fn (): IParameter => $this->boundParameter(placeholder: ':p'));
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql) => $sql);
		$qb->method('from')->willReturnCallback(function (string $table) use ($qb): IQueryBuilder {
			$this->from = $table;
			return $qb;
		});
		foreach (['where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnCallback(function (mixed $condition) use ($qb): IQueryBuilder {
				if (is_string($condition) === true) {
					$this->conditions[] = $condition;
				}

				return $qb;
			});
		}

		if ($failure !== null) {
			$qb->method('executeQuery')->willThrowException($failure);
		} else {
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturn(false);
			$result->expects($this->once())->method('closeCursor');
			$qb->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['existsTableForRegisterSchema', 'ensureTableForRegisterSchema', 'getTableNameForRegisterSchema'])
			->getMock();
		$mapper->method('existsTableForRegisterSchema')->willReturn(true);
		$mapper->expects($this->never())->method('ensureTableForRegisterSchema');
		$mapper->method('getTableNameForRegisterSchema')->willReturn(self::TABLE);

		$this->inject($mapper, 'db', $db);
		$this->inject($mapper, 'logger', new NullLogger());
		$this->inject($mapper, 'rbacHandler', null);
		$this->inject($mapper, 'searchHandler', null);

		return $mapper;
	}//end mapper()

	/**
	 * Set a private property of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $name   Property name.
	 * @param mixed       $value  Value.
	 *
	 * @return void
	 */
	private function inject(MagicMapper $mapper, string $name, mixed $value): void {
		MagicMapperFields::set($name, $mapper, $value);
	}//end inject()

	/**
	 * The register 3 / schema 7 pair.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * An administrator's find: no RBAC and no multitenancy.
	 *
	 * @param MagicMapper         $mapper The mapper.
	 * @param MagicIdentifierFind $find   The identifier and whether deleted rows count.
	 *
	 * @return void
	 */
	private function find(MagicMapper $mapper, MagicIdentifierFind $find): void {
		$mapper->findInTable($this->table(), $find, false, false);
	}//end find()

	public function testNoRowIsAnAbsentObjectAndDeletedRowsAreLeftOut(): void {
		$mapper = $this->mapper(null);

		try {
			$this->find($mapper, new MagicIdentifierFind(identifier: 'kademuur'));
			$this->fail('no row found an object');
		} catch (DoesNotExistException $e) {
			$this->assertSame('Object not found in magic table', $e->getMessage());
		}

		$this->assertSame(self::TABLE, $this->from);
		$this->assertSame('or(eq:t._id,eq:t._uuid,eq:t._slug,eq:t._uri)', $this->conditions[0], 'the identifier matches id, uuid, slug or uri');
		$this->assertContains('isNull:t._deleted', $this->conditions);
	}//end testNoRowIsAnAbsentObjectAndDeletedRowsAreLeftOut()

	public function testDeletedRowsCountWhenAskedFor(): void {
		$mapper = $this->mapper(null);

		try {
			$this->find($mapper, new MagicIdentifierFind(identifier: 'kademuur', includeDeleted: true));
			$this->fail('no row found an object');
		} catch (DoesNotExistException) {
			// Expected: the table answered no row.
		}

		$this->assertNotContains('isNull:t._deleted', $this->conditions);
	}//end testDeletedRowsCountWhenAskedFor()

	public function testAMissingTableIsAnAbsentObject(): void {
		$missing = new class('relation does not exist') extends DbException {
			public function getReason(): ?int {
				return DbException::REASON_DATABASE_OBJECT_NOT_FOUND;
			}//end getReason()
		};
		$mapper = $this->mapper($missing);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('relation does not exist');

		$this->find($mapper, new MagicIdentifierFind(identifier: 'kademuur'));
	}//end testAMissingTableIsAnAbsentObject()

	public function testAnyOtherFailureLeavesTheObjectUnknown(): void {
		$failure = new RuntimeException('connection lost');
		$mapper  = $this->mapper($failure);

		try {
			$this->find($mapper, new MagicIdentifierFind(identifier: 'kademuur'));
			$this->fail('a failed lookup was reported as an answer');
		} catch (ObjectLookupFailedException $e) {
			$this->assertSame('connection lost', $e->getMessage());
			$this->assertSame($failure, $e->getPrevious());
		}
	}//end testAnyOtherFailureLeavesTheObjectUnknown()

	public function testAnotherDatabaseErrorIsNotAnAbsentObject(): void {
		$mapper = $this->mapper(new DbException('deadlock detected'));

		$this->expectException(ObjectLookupFailedException::class);

		$this->find($mapper, new MagicIdentifierFind(identifier: 'kademuur'));
	}//end testAnotherDatabaseErrorIsNotAnAbsentObject()

	/**
	 * A bound parameter that prints as the given placeholder, as the real builder's do.
	 *
	 * @param string $placeholder The placeholder text.
	 *
	 * @return IParameter The parameter double.
	 */
	private function boundParameter(string $placeholder): IParameter {
		$parameter = $this->createMock(IParameter::class);
		$parameter->method('__toString')->willReturn($placeholder);

		return $parameter;
	}//end boundParameter()
}//end class
