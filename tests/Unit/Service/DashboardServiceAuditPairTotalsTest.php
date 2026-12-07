<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Search\Service\DashboardMappers;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCA\OpenRegister\Search\Service\DashboardSizes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * GET /api/dashboard answers each register's and each register/schema pair's
 * audit totals from one grouped read, reads each register's schemas from the
 * register it holds, and falls back to a count per entry when the grouped read fails.
 */
class DashboardServiceAuditPairTotalsTest extends TestCase {

	/**
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface $audit;

	/**
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface $registers;

	/**
	 * The scopes counted on their own, as "register/schema".
	 *
	 * @var array<int, string>
	 */
	private array $counted = [];

	protected function setUp(): void {
		$this->audit = $this->createMock(AuditTrailMapperInterface::class);
		$this->audit->method('statisticsTotals')->willReturnCallback(
			function (AuditStatisticsScope $scope): array {
				$this->counted[] = json_encode($scope->registerId) . '/' . json_encode($scope->schemaId);
				return ['total' => 100, 'size' => 1000];
			}
		);

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->registers->method('findAll')->willReturn([$this->register(id: 5, schemas: [9, 10]), $this->register(id: 6, schemas: [9])]);
		$this->registers->method('getSchemasOfRegister')->willReturnCallback(
			fn (Register $register): array => array_map(fn (int $id): Schema => $this->schema(id: $id), $register->getSchemas())
		);
		$this->registers->expects($this->never())->method('getSchemasByRegisterId');
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testOneReadOfEveryPairAnswersTotalsRegistersPairsAndOrphans(): void {
		$this->audit->expects($this->once())->method('statisticsTotalsOfEveryPair')->willReturn([
			'5' => [
				'9' => ['total' => 3, 'size' => 30],
				'10' => ['total' => 2, 'size' => 20],
				'' => ['total' => 1, 'size' => 2],
				'11' => ['total' => 7, 'size' => 70],
			],
			'6' => ['9' => ['total' => 4, 'size' => 40], '10' => ['total' => 5, 'size' => 50]],
			'' => ['9' => ['total' => 6, 'size' => 60], '' => ['total' => 8, 'size' => 80]],
			'99' => ['9' => ['total' => 9, 'size' => 90]],
		]);
		$this->audit->expects($this->never())->method('statisticsTotalsPerPair');

		$entries = array_column($this->service()->getRegistersWithSchemas(), null, 'id');

		$this->assertSame(['total' => 45, 'size' => 442], $entries['totals']['stats']['logs'], 'the instance totals are the sum over every stored pair');
		$this->assertSame(['total' => 13, 'size' => 122], $entries[5]['stats']['logs'], 'a register is the sum over its stored schema values');
		$this->assertSame(['total' => 2, 'size' => 20], $entries[5]['schemas'][1]['stats']['logs']);
		$this->assertSame(['total' => 9, 'size' => 90], $entries[6]['stats']['logs']);
		$this->assertSame(
			['total' => 36, 'size' => 352],
			$entries['orphaned']['stats']['logs'],
			'orphans: a missing register or schema (1 + 6 + 8), a schema outside its register (7 + 5), an unknown register (9)'
		);
		$this->assertSame([], $this->counted, 'nothing is counted on its own');
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-audit-totals-one-read/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testTheEveryPairMemoDoesNotOutliveTheAnswer(): void {
		$this->audit->expects($this->exactly(2))->method('statisticsTotalsOfEveryPair')->willReturnOnConsecutiveCalls(
			['5' => ['9' => ['total' => 3, 'size' => 30]]],
			null
		);
		$this->audit->method('statisticsTotalsPerPair')->willReturn([]);

		$service = $this->service();
		$service->getRegistersWithSchemas();
		$this->assertSame([], $this->counted);
		$service->getRegistersWithSchemas();

		$this->assertSame(['null/null', 'null/null'], $this->counted, 'without the every-pair read the instance totals and orphans are counted again');
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-1.1
	 *
	 * @return void
	 */
	public function testATotalsOnlyAnswerHoldsTheTotalsAndOrphansAndNoRegisterEntry(): void {
		$this->audit->method('statisticsTotalsOfEveryPair')->willReturn([
			'5' => ['9' => ['total' => 3, 'size' => 30], '11' => ['total' => 7, 'size' => 70]],
			'' => ['' => ['total' => 8, 'size' => 80]],
		]);

		$service = $this->service();
		$totalsOnly = $service->getDashboardTotals();
		$full = array_column($service->getRegistersWithSchemas(), null, 'id');

		$this->assertSame(['totals', 'orphaned'], array_column($totalsOnly, 'id'));
		$this->assertSame($full['totals']['stats'], $totalsOnly[0]['stats'], 'the same totals as the full answer');
		$this->assertSame($full['orphaned']['stats'], $totalsOnly[1]['stats'], 'the same orphans as the full answer');
	}

	public function testRegisterAndPairTotalsComeFromOneGroupedRead(): void {
		$this->audit->expects($this->once())->method('statisticsTotalsPerPair')->with([5, 6])->willReturn([
			'5' => ['9' => ['total' => 3, 'size' => 30], '' => ['total' => 1, 'size' => 2]],
			'6' => ['9' => ['total' => 4, 'size' => 40]],
		]);

		$entries = array_column($this->service()->getRegistersWithSchemas(), null, 'id');

		$this->assertSame(['total' => 4, 'size' => 32], $entries[5]['stats']['logs'], 'a register is the sum over its stored schema values');
		$this->assertSame(['total' => 3, 'size' => 30], $entries[5]['schemas'][0]['stats']['logs']);
		$this->assertSame(['total' => 0, 'size' => 0], $entries[5]['schemas'][1]['stats']['logs'], 'a pair without rows has zero totals');
		$this->assertSame(['total' => 4, 'size' => 40], $entries[6]['stats']['logs']);
		$this->assertSame(['null/null', 'null/null'], $this->counted, 'only the instance totals and the orphans are counted on their own');
	}

	public function testAFailedGroupedReadCountsEachEntryOnItsOwn(): void {
		$this->audit->method('statisticsTotalsPerPair')->willThrowException(new RuntimeException('no grouped read'));

		$entries = array_column($this->service()->getRegistersWithSchemas(), null, 'id');

		$this->assertSame(['total' => 100, 'size' => 1000], $entries[5]['stats']['logs']);
		$this->assertSame(['null/null', '5/null', '5/9', '5/10', '6/null', '6/9', 'null/null'], $this->counted);
	}

	public function testTheGroupedTotalsDoNotOutliveTheAnswer(): void {
		$this->audit->expects($this->exactly(2))->method('statisticsTotalsPerPair')->willReturn([]);

		$service = $this->service();
		$service->getRegistersWithSchemas();
		$service->getRegistersWithSchemas();

		$this->assertCount(4, $this->counted, 'each answer reads its own grouped totals');
	}

	private function service(): DashboardService {
		$tables = $this->createMock(MagicMapper::class);
		$tables->method('rememberPairCounts')->willReturnCallback(static fn (callable $work): mixed => $work());
		$tables->method('getStatistics')->willReturn(['total' => 0, 'size' => 0, 'invalid' => 0, 'deleted' => 0, 'locked' => 0]);
		$logger = $this->createMock(LoggerInterface::class);
		$catalog = new SchemaCatalog(registers: $this->registers, schemas: $this->createMock(SchemaMapperInterface::class), tables: $tables);

		return new DashboardService(
			new DashboardMappers($catalog, $this->audit, $this->createMock(WebhookLogMapper::class)),
			$this->createMock(DashboardSizes::class),
			$logger
		);
	}

	private function register(int $id, array $schemas): Register {
		$register = new Register();
		$register->setId($id);
		$ref = new \ReflectionProperty($register, 'schemas');
		$ref->setValue($register, $schemas);
		return $register;
	}

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}
}//end class
