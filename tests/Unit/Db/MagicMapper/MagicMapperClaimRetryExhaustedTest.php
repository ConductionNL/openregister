<?php

/**
 * MagicMapper's lock claim gives up after its second conditional UPDATE also
 * matches no row: the row kept changing under the claim.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectLock;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Exception;
use OCA\OpenRegister\Db\LockTerms;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicLockClaim;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * Tests for a claim whose row keeps changing.
 */
#[CoversClass(MagicMapper::class)]
#[UsesClass(MagicLockClaim::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(LockTerms::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectLock::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
class MagicMapperClaimRetryExhaustedTest extends TestCase {

	/**
	 * The rows each conditional UPDATE changes, in order.
	 *
	 * @var list<int>
	 */
	private array $rows = [];

	/**
	 * What a fresh read of the row returns (JSON or false).
	 *
	 * @var string|false
	 */
	private string|false $stored = false;

	/**
	 * Events dispatched.
	 *
	 * @var list<string>
	 */
	private array $events = [];

	/**
	 * A mapper over a recording connection, for the given signed-in user (null for none).
	 *
	 * @param string|null $user The signed-in user.
	 *
	 * @return MagicMapper
	 */
	private function mapper(?string $user): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['updateObjectEntity', 'getTableNameForRegisterSchema'])
			->getMock();
		$mapper->method('updateObjectEntity')->willReturnArgument(0);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_2');

		$session = $this->createMock(IUserSession::class);
		$account = null;
		if ($user !== null) {
			$account = $this->createMock(IUser::class);
			$account->method('getUID')->willReturn($user);
		}

		$session->method('getUser')->willReturn($account);
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->events[] = (new \ReflectionClass($event))->getShortName();
			}
		);

		foreach (['userSession' => $session, 'eventDispatcher' => $events, 'logger' => new NullLogger(), 'db' => $this->db()] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * A connection whose UPDATEs change the queued number of rows.
	 *
	 * @return IDBConnection
	 */
	private function db(): IDBConnection {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		foreach (['update', 'set', 'where', 'andWhere', 'select', 'from'] as $verb) {
			$qb->method($verb)->willReturnSelf();
		}

		$qb->method('executeStatement')->willReturnCallback(fn (): int => (array_shift($this->rows) ?? 0));
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturnCallback(fn () => $this->stored);
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_POSTGRES);

		return $db;
	}//end db()

	/**
	 * A stored object.
	 *
	 * @param array|null $locked Its lock as read.
	 *
	 * @return ObjectEntity
	 */
	private static function object(?array $locked=null): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setLocked($locked);

		return $entity;
	}//end object()

	/**
	 * The register and schema.
	 *
	 * @return array{0: Register, 1: Schema}
	 */
	private static function table(): array {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);

		return [$register, $schema];
	}//end table()

	public function testAClaimWhoseRowKeepsChangingIsNotHeld(): void {
		[$register, $schema] = self::table();
		$entity = self::object();

		$this->rows   = [0, 0, 1];
		$this->stored = false;
		$this->assertFalse($this->mapper(user: null)->claimObjectEntity($entity, new RegisterSchema(register: $register, schema: $schema), 'worker-a', new LockTerms(duration: 60)));

		$this->assertSame([1], $this->rows, 'exactly two UPDATEs ran');
		$this->assertNull($entity->getLocked(), 'the entity carries the lock the table holds: none');
		$this->assertSame([], $this->events);
	}//end testAClaimWhoseRowKeepsChangingIsNotHeld()

	public function testALockWhoseRowKeepsChangingIsRefusedWithoutAHolder(): void {
		[$register, $schema] = self::table();
		$entity = self::object();

		$this->rows   = [0, 0];
		$this->stored = false;
		try {
			$this->mapper(user: 'anna')->lockIn(new RegisterSchema($register, $schema), new MagicObjectLock($entity, 60));
			$this->fail('A lock that could not be stored must be refused.');
		} catch (Exception $e) {
			$this->assertSame('Object is locked by another holder', $e->getMessage());
		}

		$this->assertSame([], $this->rows);
		$this->assertSame([], $this->events);
	}//end testALockWhoseRowKeepsChangingIsRefusedWithoutAHolder()
}//end class
