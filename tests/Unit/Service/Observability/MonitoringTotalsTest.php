<?php

/**
 * The raw object and row counts behind the Monitoring tab.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\Service\Observability\MonitoringTotals;
use OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Observability\MonitoringTotals::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
final class MonitoringTotalsTest extends TestCase {

	public function testTheObjectsAreSummedOverEveryFamilyAndSample(): void {
		$objects = $this->createMock(ObjectCountMetricsProvider::class);
		$objects->method('metrics')->willReturn(
			[
				new MetricSample(name: 'a', type: 'gauge', help: 'h', samples: [['labels' => [], 'value' => 40], ['labels' => [], 'value' => '2']]),
				new MetricSample(name: 'b', type: 'gauge', help: 'h', samples: [['labels' => [], 'value' => 7]]),
			]
		);

		$this->assertSame(49, (new MonitoringTotals(db: $this->createMock(IDBConnection::class), objects: $objects))->objects());
	}//end testTheObjectsAreSummedOverEveryFamilyAndSample()

	public function testNoFamiliesCountZeroObjects(): void {
		$objects = $this->createMock(ObjectCountMetricsProvider::class);
		$objects->method('metrics')->willReturn([]);

		$this->assertSame(0, (new MonitoringTotals(db: $this->createMock(IDBConnection::class), objects: $objects))->objects());
	}//end testNoFamiliesCountZeroObjects()

	public function testTheRowsOfTheNamedTableAreCountedAndTheCursorClosed(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn('12');
		$result->expects($this->once())->method('closeCursor');
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(IQueryFunction::class));
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('func')->willReturn($func);
		$qb->method('select')->willReturnSelf();
		$qb->expects($this->once())->method('from')->with('openregister_registers')->willReturnSelf();
		$qb->method('executeQuery')->willReturn($result);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$totals = new MonitoringTotals(db: $db, objects: $this->createMock(ObjectCountMetricsProvider::class));

		$this->assertSame(12, $totals->rows(table: 'openregister_registers'));
	}//end testTheRowsOfTheNamedTableAreCountedAndTheCursorClosed()

	public function testAFailingCountThrows(): void {
		$objects = $this->createMock(ObjectCountMetricsProvider::class);
		$objects->method('metrics')->willThrowException(new RuntimeException('db down'));

		$this->expectException(RuntimeException::class);
		(new MonitoringTotals(db: $this->createMock(IDBConnection::class), objects: $objects))->objects();
	}//end testAFailingCountThrows()
}//end class
