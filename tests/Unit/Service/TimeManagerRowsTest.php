<?php

/**
 * TimeManager rows are read for their owner and written the way TimeManager writes them.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Service\TimeManagerNewRow;
use OCA\OpenRegister\Service\TimeManagerOwnedRow;
use OCA\OpenRegister\Service\TimeManagerRows;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\TimeManagerRows::class)]
#[CoversClass(\OCA\OpenRegister\Service\TimeManagerNewRow::class)]
#[CoversClass(\OCA\OpenRegister\Service\TimeManagerOwnedRow::class)]
class TimeManagerRowsTest extends TestCase {

	private IDBConnection&MockObject $db;

	/**
	 * Every table an insert went to, with its values: [table, values].
	 *
	 * @var array<int, array{0: string, 1: array<string, string>}>
	 */
	private array $inserts = [];

	/**
	 * The conditions of the last select: [column, value].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $conditions = [];

	/**
	 * Every named parameter's type, in the order they were made.
	 *
	 * @var array<int, mixed>
	 */
	private array $typeLog = [];

	/**
	 * The parameter type each inserted column was bound with.
	 *
	 * @var array<string, mixed>
	 */
	private array $types = [];

	protected function setUp(): void {
		parent::setUp();
		$this->db = $this->createMock(IDBConnection::class);
	}

	/**
	 * A query builder that answers the given rows to a select and records inserts and conditions.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows a select answers.
	 */
	private function givenRows(array $rows): void {
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder(rows: $rows));
	}

	private function queryBuilder(array $rows): IQueryBuilder {
		$table = '';
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(function (string $column, mixed $value): string {
			$this->conditions[] = [$column, $value];
			return $column;
		});

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(function (mixed $value, mixed $type = IQueryBuilder::PARAM_STR): mixed {
			$this->typeLog[] = $type;
			return $value;
		});
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults', 'orderBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('insert')->willReturnCallback(function (string $name) use (&$table, $qb): IQueryBuilder {
			$table = $name;
			return $qb;
		});
		$qb->method('values')->willReturnCallback(function (array $values) use (&$table, $qb): IQueryBuilder {
			$this->inserts[] = [$table, $values];
			$this->types     = array_combine(array_keys($values), array_slice($this->typeLog, -count($values)));
			return $qb;
		});
		$qb->method('executeQuery')->willReturn($result);
		$qb->method('executeStatement')->willReturn(1);

		return $qb;
	}

	public function testALiveRowOfTheUserIsLiveAndTheLookupIsScopedToThem(): void {
		$this->givenRows([['uuid' => 't-1', 'status' => null]]);

		$this->assertTrue((new TimeManagerRows($this->db))->isLive(TimeManagerRows::TASKS, new TimeManagerOwnedRow('t-1', 'anna')));
		$this->assertSame([['uuid', 't-1'], ['user_id', 'anna']], $this->conditions);
	}

	public function testADeletedOrMissingRowIsNotLive(): void {
		$this->givenRows([['uuid' => 't-1', 'status' => 'deleted']]);
		$this->assertFalse((new TimeManagerRows($this->db))->isLive(TimeManagerRows::TASKS, new TimeManagerOwnedRow('t-1', 'anna')));

		$none = $this->createMock(IDBConnection::class);
		$this->db = $none;
		$this->givenRows([]);
		$this->assertFalse((new TimeManagerRows($this->db))->isLive(TimeManagerRows::CLIENTS, new TimeManagerOwnedRow('c-1', 'anna')));
	}

	public function testTheFirstLiveProjectWithTheExactNameIsFound(): void {
		$this->givenRows([
			['uuid' => 'p-deleted', 'name' => 'Pipelinq', 'status' => 'deleted'],
			['uuid' => 'p-other', 'name' => 'pipelinq', 'status' => null],
			['uuid' => 'p-1', 'name' => 'Pipelinq', 'status' => 'active'],
			['uuid' => 'p-2', 'name' => 'Pipelinq', 'status' => null],
		]);

		$this->assertSame('p-1', (new TimeManagerRows($this->db))->projectNamed(new TimeManagerOwnedRow('client-1', 'anna'), 'Pipelinq'));
		$this->assertSame([['client_uuid', 'client-1'], ['user_id', 'anna']], $this->conditions);
	}

	public function testNoMatchingProjectIsNull(): void {
		$this->givenRows([['uuid' => 'p-1', 'name' => 'Sales', 'status' => null]]);

		$this->assertNull((new TimeManagerRows($this->db))->projectNamed(new TimeManagerOwnedRow('client-1', 'anna'), 'Pipelinq'));
	}

	public function testAnInsertCarriesOwnerUuidTimestampsAndCommit(): void {
		$this->givenRows([]);

		$row  = new TimeManagerNewRow(TimeManagerRows::TASKS, ['name' => 'Zaak 12', 'project_uuid' => 'p-1', 'billable' => true]);
		$uuid = (new TimeManagerRows($this->db))->insert($row, ['anna', 'commit-1']);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
		[$table, $values] = $this->inserts[0];
		$this->assertSame(TimeManagerRows::TASKS, $table);
		$this->assertSame(['name', 'project_uuid', 'billable', 'user_id', 'uuid', 'created', 'changed', 'commit', 'status'], array_keys($values));
		$this->assertSame('', $values['status']);
		$this->assertTrue($values['billable']);
		$this->assertSame(IQueryBuilder::PARAM_BOOL, $this->types['billable']);
		$this->assertSame(IQueryBuilder::PARAM_STR, $this->types['name']);
		$this->assertSame('Zaak 12', $values['name']);
		$this->assertSame('anna', $values['user_id']);
		$this->assertSame($uuid, $values['uuid']);
		$this->assertSame('commit-1', $values['commit']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $values['created']);
		$this->assertSame($values['created'], $values['changed']);
	}

	public function testANewCommitIsWrittenForTheUser(): void {
		$this->givenRows([]);

		$commit = (new TimeManagerRows($this->db))->newCommit('anna');

		[$table, $values] = $this->inserts[0];
		$this->assertSame('timemanager_commit', $table);
		$this->assertSame(['user_id', 'commit', 'created'], array_keys($values));
		$this->assertSame('anna', $values['user_id']);
		$this->assertSame($commit, $values['commit']);
	}

	public function testAStampIsUtcInTimeManagersFormat(): void {
		$moment = new DateTimeImmutable('2026-11-29 10:15:00', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2026-11-29 09:15:00', TimeManagerRows::stamp($moment));
	}

	public function testWorkThatReturnsIsCommittedAndItsResultReturned(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$this->assertSame('link-1', (new TimeManagerRows($this->db))->transactional(fn (): string => 'link-1'));
	}

	public function testWorkThatThrowsIsRolledBackAndTheErrorPassedOn(): void {
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('disk full');
		(new TimeManagerRows($this->db))->transactional(function (): never {
			throw new RuntimeException('disk full');
		});
	}
}
