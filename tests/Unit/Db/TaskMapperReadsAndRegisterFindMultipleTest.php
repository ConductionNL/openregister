<?php

/**
 * TaskMapper's per-assignee, per-object and per-key reads, and RegisterMapper::findMultiple()'s skip rules.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * TaskMapper findOpenAssignedTo/findByObjectUuid/findByKey; RegisterMapper findMultiple.
 */
#[CoversClass(\OCA\OpenRegister\Db\TaskMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterLookup::class)]
final class TaskMapperReadsAndRegisterFindMultipleTest extends TestCase {
	use RecordsQueries;

	/**
	 * Log lines, as "level message".
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	public function testAnAssigneesOpenTasksAreReadAfterAnIdInIdOrder(): void {
		(new TaskMapper($this->recordingDb()))->findOpenAssignedTo('anna', 40, 25);

		$this->assertSame(
			'select(*) from(openregister_tasks) where(eq(assignee, :p0)) andWhere(eq(is_terminal, :p1)) andWhere(gt(id, :p2)) orderBy(id, ASC) setMaxResults(25) executeQuery()',
			$this->sql()
		);
		$this->assertSame([false, IQueryBuilder::PARAM_BOOL], $this->params[':p1']);
		$this->assertSame([40, IQueryBuilder::PARAM_INT], $this->params[':p2']);
	}//end testAnAssigneesOpenTasksAreReadAfterAnIdInIdOrder()

	public function testTasksOfAnObjectAndOfAKeyInIdOrder(): void {
		$mapper = new TaskMapper($this->recordingDb());
		$mapper->findByObjectUuid('o-1');
		$mapper->findByKey('intake-check');

		$this->assertSame('select(*) from(openregister_tasks) where(eq(object_uuid, :p0)) orderBy(id, ASC) executeQuery()', $this->sql(0));
		$this->assertSame('select(*) from(openregister_tasks) where(eq(task_key, :p1)) orderBy(id, ASC) executeQuery()', $this->sql(1));
		$this->assertSame(['o-1', 'intake-check'], $this->boundValues());
	}//end testTasksOfAnObjectAndOfAKeyInIdOrder()

	public function testFindMultipleSkipsUnresolvedAndBrokenIdsAndKeepsTheOrder(): void {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = $level.' '.$message;
				}
			);
		}

		$mapper = $this->registerMapper($logger);
		$mapper->method('find')->willReturnCallback(
			static function (int|string $id, bool $_rbac, bool $_multitenancy): Register {
				if ($_rbac !== false || $_multitenancy !== true) {
					throw new RuntimeException('flags not passed on');
				}

				return match ($id) {
					2 => throw new DoesNotExistException('gone'),
					3 => throw new MultipleObjectsReturnedException('two'),
					4 => throw new DbException('db down'),
					default => (static function () use ($id): Register {
						$register = new Register();
						$register->setId((int) $id);
						return $register;
					})(),
				};
			}
		);

		$found = $mapper->findMultiple([5, 2, 3, 4, 1], _rbac: false);

		$this->assertSame([5, 1], array_map(static fn (Register $r): int => $r->getId(), $found));
		$this->assertSame(
			[
				'debug [RegisterMapper] findMultiple skips a register id that does not resolve',
				'debug [RegisterMapper] findMultiple skips a register id that does not resolve',
				'warning [RegisterMapper] findMultiple skips a register after a database error',
			],
			$this->logged
		);
	}//end testFindMultipleSkipsUnresolvedAndBrokenIdsAndKeepsTheOrder()

	public function testFindMultipleLetsAnyOtherFailureThrough(): void {
		$mapper = $this->registerMapper($this->createMock(LoggerInterface::class));
		$mapper->method('find')->willThrowException(new RuntimeException('refused'));

		$this->expectExceptionMessage('refused');
		$mapper->findMultiple([1]);
	}//end testFindMultipleLetsAnyOtherFailureThrough()

	/**
	 * A register mapper with find() stubbed and the given logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return RegisterMapper&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function registerMapper(LoggerInterface $logger): RegisterMapper {
		return $this->getMockBuilder(RegisterMapper::class)
			->setConstructorArgs([
				$this->createMock(IDBConnection::class),
				new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
				$this->createMock(IAppConfig::class),
				new RegisterMapperServices(
					schemaMapper: $this->createMock(SchemaMapper::class),
					container: $this->createMock(ContainerInterface::class),
					eventDispatcher: $this->createMock(IEventDispatcher::class),
					logger: $logger
				),
			])
			->onlyMethods(['find'])
			->getMock();
	}//end registerMapper()
}//end class
