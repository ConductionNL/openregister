<?php

/**
 * AuditTrailMapper's destruction queries and its administrative retention.
 *
 * A destruction query always asks for destruction entries since a moment taken in UTC, and adds
 * the register, schema and actor only when the query names them; the oldest destruction is a
 * UTC moment, or null when there is none or the stored value is not a date. An administrative
 * entry is stamped by the container's administrative retention, or by the default period when
 * the container cannot give one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\DestructionQuery;
use OCA\OpenRegister\Service\Audit\AdministrativeRetention;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DestructionQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AdministrativeRetention::class)]
final class AuditTrailMapperSoftPathsDirectTest extends TestCase {

	/**
	 * Debug lines logged.
	 *
	 * @var array<int, string>
	 */
	private array $debug = [];

	/**
	 * The conditions a query builder double was given, as [method, condition].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $conditions = [];

	/**
	 * The named parameters a query builder double was given, as [value, type].
	 *
	 * @var array<int, array{0: mixed, 1: mixed}>
	 */
	private array $parameters = [];

	/**
	 * A mapper with the given container and database.
	 *
	 * @param ContainerInterface|null $container The container.
	 * @param IDBConnection|null $db The database.
	 *
	 * @return AuditTrailMapper The mapper.
	 */
	private function mapper(?ContainerInterface $container = null, ?IDBConnection $db = null): AuditTrailMapper {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			function (string $message): void {
				$this->debug[] = $message;
			}
		);

		$mapper = (new ReflectionClass(AuditTrailMapper::class))->newInstanceWithoutConstructor();
		$values = [
			'container' => ($container ?? $this->createMock(ContainerInterface::class)),
			'logger' => $logger,
			'db' => ($db ?? $this->createMock(IDBConnection::class)),
			'tableName' => 'openregister_audit_trails',
		];
		foreach ($values as $name => $value) {
			(new ReflectionProperty(AuditTrailMapper::class, $name))->setValue($mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * A query builder that records its conditions and parameters.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function recordingQueryBuilder(): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'gte'] as $operator) {
			$expr->method($operator)->willReturnCallback(
				static fn (string $column, mixed $value): string => $column . ' ' . $operator . ' ' . $value
			);
		}

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type = IQueryBuilder::PARAM_STR): string {
				$this->parameters[] = [$value, $type];

				return ':p' . (count($this->parameters) - 1);
			}
		);
		foreach (['where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnCallback(
				function (mixed $condition) use ($method, $qb): IQueryBuilder {
					$this->conditions[] = [$method, (string)$condition];

					return $qb;
				}
			);
		}

		return $qb;
	}//end recordingQueryBuilder()

	/**
	 * Call the private destruction filter.
	 *
	 * @param DestructionQuery $query The query.
	 *
	 * @return void
	 */
	private function whereDestruction(DestructionQuery $query): void {
		(new ReflectionMethod(AuditTrailMapper::class, 'whereDestruction'))->invoke($this->mapper(), $this->recordingQueryBuilder(), $query);
	}//end whereDestruction()

	// ---------------------------------------------------- destruction query

	/**
	 * A bare query asks for destruction entries since the moment, taken in UTC.
	 *
	 * @return void
	 */
	public function testADestructionQueryAsksForDestructionsSinceTheMomentInUtc(): void {
		$this->whereDestruction(new DestructionQuery(since: new DateTimeImmutable('2026-12-08T12:00:00+02:00')));

		$this->assertSame([['where', 'action eq :p0'], ['andWhere', 'created gte :p1']], $this->conditions);
		$this->assertSame(DestructionQuery::DESTRUCTION_ACTION, $this->parameters[0][0]);
		$since = $this->parameters[1][0];
		$this->assertInstanceOf(DateTime::class, $since);
		$this->assertSame('2026-12-08 10:00:00 UTC', $since->format('Y-m-d H:i:s T'));
		$this->assertSame(IQueryBuilder::PARAM_DATETIME_MUTABLE, $this->parameters[1][1]);
	}//end testADestructionQueryAsksForDestructionsSinceTheMomentInUtc()

	/**
	 * Register, schema and actor narrow the query when they are named.
	 *
	 * @return void
	 */
	public function testRegisterSchemaAndActorNarrowTheQuery(): void {
		$this->whereDestruction(new DestructionQuery(since: new DateTimeImmutable('2026-12-08T10:00:00Z'), registerId: 3, schemaId: 8, actor: 'anja'));

		$this->assertSame(
			[['where', 'action eq :p0'], ['andWhere', 'created gte :p1'], ['andWhere', 'register eq :p2'], ['andWhere', 'schema eq :p3'], ['andWhere', 'user eq :p4']],
			$this->conditions
		);
		$this->assertSame([3, IQueryBuilder::PARAM_INT], $this->parameters[2]);
		$this->assertSame([8, IQueryBuilder::PARAM_INT], $this->parameters[3]);
		$this->assertSame('anja', $this->parameters[4][0]);
	}//end testRegisterSchemaAndActorNarrowTheQuery()

	/**
	 * The oldest destruction is a UTC moment, or null when there is none or it is not a date.
	 *
	 * @return void
	 */
	public function testTheOldestDestruction(): void {
		$answers = ['2026-01-02 03:04:05', 'not a date', false, ''];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use (&$answers): IQueryBuilder {
				$result = $this->createMock(IResult::class);
				$result->method('fetchOne')->willReturn(array_shift($answers));
				$qb = $this->recordingQueryBuilder();
				$qb->method('select')->willReturnSelf();
				$qb->method('from')->willReturnSelf();
				$qb->method('executeQuery')->willReturn($result);

				return $qb;
			}
		);
		$mapper = $this->mapper(db: $db);

		// The stored value is UTC whatever the server's own zone is.
		$zone = date_default_timezone_get();
		date_default_timezone_set('Europe/Amsterdam');
		try {
			$oldest = $mapper->oldestDestruction();
		} finally {
			date_default_timezone_set($zone);
		}

		$this->assertSame('2026-01-02 03:04:05 UTC', $oldest?->format('Y-m-d H:i:s T'));
		$this->assertNull($mapper->oldestDestruction());
		$this->assertNull($mapper->oldestDestruction());
		$this->assertNull($mapper->oldestDestruction());
	}//end testTheOldestDestruction()

	// ------------------------------------------------ administrative retention

	/**
	 * An administrative entry is stamped by the container's administrative retention.
	 *
	 * @return void
	 */
	public function testAnAdministrativeEntryIsStampedByTheContainersRetention(): void {
		$row = new AuditTrail();
		$row->setCategory(AuditCategory::ADMINISTRATIVE);
		$retention = $this->createMock(AdministrativeRetention::class);
		$retention->expects($this->once())->method('apply')->with($row)->willReturn($row);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(AdministrativeRetention::class)->willReturn($retention);

		$this->assertSame($row, $this->mapper(container: $container)->stampCategory($row));
		$this->assertSame([], $this->debug);
	}//end testAnAdministrativeEntryIsStampedByTheContainersRetention()

	/**
	 * Without one from the container the default retention is used, and a failure is logged.
	 *
	 * @return void
	 */
	public function testTheDefaultRetentionWhenTheContainerHasNone(): void {
		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('not wired'));
		$foreign = $this->createMock(ContainerInterface::class);
		$foreign->method('get')->willReturn(new \stdClass());
		$method = new ReflectionMethod(AuditTrailMapper::class, 'administrativeRetention');

		$this->assertInstanceOf(AdministrativeRetention::class, $method->invoke($this->mapper(container: $failing)));
		$this->assertSame(['[AuditTrailMapper] Administrative retention unavailable, using the default: not wired'], $this->debug);

		$this->debug = [];
		$this->assertInstanceOf(AdministrativeRetention::class, $method->invoke($this->mapper(container: $foreign)));
		$this->assertSame([], $this->debug);
	}//end testTheDefaultRetentionWhenTheContainerHasNone()
}//end class
