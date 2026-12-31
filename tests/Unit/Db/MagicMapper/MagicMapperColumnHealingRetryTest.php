<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MagicMapper: an insert or update that fails on a missing declared column mends the table and runs again.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\MagicMapper\MissingColumnHealing;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Locks the retry of a failed write: the savepoint is rolled back first, the table is mended once, the write runs again.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
#[CoversClass(MagicMapper::class)]
#[UsesClass(MagicRowWrite::class)]
#[UsesClass(MissingColumnHealing::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
final class MagicMapperColumnHealingRetryTest extends TestCase
{

	private const MISSING = 'SQLSTATE[42703]: Undefined column: 7 ERROR: column "catalogus" does not exist';

	/**
	 * What happened, in order: statements, savepoint rollbacks and mends.
	 *
	 * @var list<string>
	 */
	private array $events = [];

	/**
	 * Failures the next statements throw, in order; a null entry succeeds.
	 *
	 * @var list<string|null>
	 */
	private array $failures = [];

	/**
	 * A mapper whose table work is recorded, over a connection whose statements fail as queued.
	 *
	 * @return MagicMapper
	 */
	private function mapper(): MagicMapper
	{
		$mapper = new class() extends MagicMapper {

			/** @var list<string> */
			public array $events = [];

			public function __construct()
			{
			}

			public function forgetVerifiedColumns(Register $register, Schema $schema): void
			{
				$this->events[] = 'forget';
			}

			public function ensureTableForRegisterSchema(Register $register, Schema $schema): bool
			{
				$this->events[] = 'ensure';
				return true;
			}
		};

		$mapper->events = &$this->events;
		$base           = new ReflectionClass(MagicMapper::class);
		$base->getProperty('db')->setValue(objectOrValue: $mapper, value: $this->connection());
		$base->getProperty('logger')->setValue(objectOrValue: $mapper, value: $this->createStub(originalClassName: LoggerInterface::class));
		$base->getProperty('objectIndex')->setValue(objectOrValue: $mapper, value: null);

		return $mapper;
	}//end mapper()

	private function connection(): IDBConnection
	{
		$expr = $this->createStub(originalClassName: IExpressionBuilder::class);
		$qb   = $this->createStub(originalClassName: IQueryBuilder::class);
		foreach (['insert', 'update', 'setValue', 'set', 'where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeStatement')->willReturnCallback(
			function (): int {
				$failure = array_shift($this->failures);
				$this->events[] = 'statement';
				if ($failure !== null) {
					throw new Exception($failure);
				}

				return 1;
			}
		);

		$db = $this->createStub(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('inTransaction')->willReturn(true);
		$db->method('lastInsertId')->willReturn(5);
		$db->method('rollBack')->willReturnCallback(
			function (): bool {
				$this->events[] = 'rollback';
				return true;
			}
		);

		return $db;
	}//end connection()

	private function write(): MagicRowWrite
	{
		$write      = new MagicRowWrite(objectData: [], register: new Register(), schema: new Schema(), tableName: 'oc_t');
		$write->row = ['_uuid' => 'u-1', 'catalog' => 'x'];
		$write->uuid = 'u-1';

		return $write;
	}//end write()

	private function call(MagicMapper $mapper, string $method, MagicRowWrite $write): mixed
	{
		return (new ReflectionClass(MagicMapper::class))->getMethod(name: $method)->invoke($mapper, $write);
	}//end call()

	public function testAnInsertRunsAgainAfterTheTableIsMended(): void
	{
		$this->failures = [self::MISSING, null];
		$write          = $this->write();

		$uuid = $this->call(mapper: $this->mapper(), method: 'insertClaimedRow', write: $write);

		$this->assertSame(expected: 'u-1', actual: $uuid);
		$this->assertSame(expected: 5, actual: $write->insertedId);
		$this->assertSame(
			expected: ['statement', 'rollback', 'forget', 'ensure', 'statement'],
			actual: $this->events,
			message: 'the savepoint is rolled back, the remembered check forgotten, the table ensured, then the insert runs again'
		);
	}//end testAnInsertRunsAgainAfterTheTableIsMended()

	public function testASecondMissingColumnFailureOfTheInsertIsThrown(): void
	{
		$this->failures = [self::MISSING, self::MISSING];

		try {
			$this->call(mapper: $this->mapper(), method: 'insertClaimedRow', write: $this->write());
			$this->fail(message: 'the second failure should reach the caller');
		} catch (Exception $error) {
			$this->assertSame(expected: self::MISSING, actual: $error->getMessage());
		}

		$this->assertSame(expected: 1, actual: count(array_keys($this->events, 'ensure', true)), message: 'the table is mended once');
	}//end testASecondMissingColumnFailureOfTheInsertIsThrown()

	public function testAnInsertFailureOfAnotherKindIsNotMended(): void
	{
		$this->failures = ['SQLSTATE[08006]: connection lost'];

		try {
			$this->call(mapper: $this->mapper(), method: 'insertClaimedRow', write: $this->write());
			$this->fail(message: 'the failure should reach the caller');
		} catch (Exception $error) {
			$this->assertStringContainsString(needle: 'connection lost', haystack: $error->getMessage());
		}

		$this->assertNotContains(needle: 'ensure', haystack: $this->events);
	}//end testAnInsertFailureOfAnotherKindIsNotMended()

	public function testAnUpdateRunsAgainAfterTheTableIsMended(): void
	{
		$this->failures = [self::MISSING, null];

		$changed = $this->call(mapper: $this->mapper(), method: 'updateObjectInRegisterSchemaTable', write: $this->write());

		$this->assertSame(expected: 1, actual: $changed);
		$this->assertSame(
			expected: ['statement', 'rollback', 'forget', 'ensure', 'statement'],
			actual: $this->events,
			message: 'the savepoint is rolled back before the table is mended and the update runs again'
		);
	}//end testAnUpdateRunsAgainAfterTheTableIsMended()

	public function testASecondMissingColumnFailureOfTheUpdateIsThrown(): void
	{
		$this->failures = [self::MISSING, self::MISSING];

		try {
			$this->call(mapper: $this->mapper(), method: 'updateObjectInRegisterSchemaTable', write: $this->write());
			$this->fail(message: 'the second failure should reach the caller');
		} catch (Exception $error) {
			$this->assertSame(expected: self::MISSING, actual: $error->getMessage());
		}

		$this->assertSame(expected: 1, actual: count(array_keys($this->events, 'ensure', true)), message: 'the table is mended once');
	}//end testASecondMissingColumnFailureOfTheUpdateIsThrown()
}//end class
