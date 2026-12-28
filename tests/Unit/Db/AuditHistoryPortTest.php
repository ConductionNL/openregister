<?php

/**
 * The audit trail mapper answers Core's audit history port, and Core's map binds both audit ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder;
use OCA\OpenRegister\Db\AuditTrail\AuditStatisticsScope;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ComplianceMapperBindings;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * The history port is the mapper's Core interface; the recorder port is a Core adapter over it.
 */
class AuditHistoryPortTest extends TestCase {

	public function testTheMapperInterfaceExtendsTheHistoryPort(): void {
		$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, AuditHistoryInterface::class));
		$this->assertTrue(is_subclass_of(AuditTrailMapper::class, AuditHistoryInterface::class));
	}//end testTheMapperInterfaceExtendsTheHistoryPort()

	public function testCoresMapBindsBothAuditPortsAndComplianceBindsTheMapper(): void {
		$this->assertSame(AuditTrailMapperInterface::class, DbRegistrar::bindings()[AuditHistoryInterface::class] ?? null);
		$this->assertSame(AuditTrailRecorder::class, DbRegistrar::bindings()[AuditRecorderInterface::class] ?? null);
		$this->assertSame(AuditTrailMapper::class, ComplianceMapperBindings::BINDINGS[AuditTrailMapperInterface::class] ?? null);
	}//end testCoresMapBindsBothAuditPortsAndComplianceBindsTheMapper()

	public function testThePortsNameNoAuditRow(): void {
		foreach ([AuditHistoryInterface::class, AuditRecorderInterface::class] as $port) {
			$file = (string) (new ReflectionClass($port))->getFileName();
			$code = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file));
			$this->assertDoesNotMatchRegularExpression('~\\\\Db\\\\AuditTrail;|ObjectAuditEvent|ExportOutcome~', $code, $port);
		}
	}//end testThePortsNameNoAuditRow()

	public function testStatisticsKeysEachPartAsItsOwnMethodReturnsIt(): void {
		$scope = new AuditStatisticsScope(registerId: 5, schemaId: 9);
		$mapper = $this->getMockBuilder(AuditTrailMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['statisticsTotals', 'actionChartData', 'actionDistribution', 'mostActiveObjects'])
			->getMock();
		$mapper->expects($this->once())->method('statisticsTotals')->with($this->identicalTo($scope))->willReturn(['total' => 7, 'size' => 120]);
		$mapper->expects($this->once())->method('actionChartData')->with($this->identicalTo($scope))->willReturn(['labels' => ['2026-01-02']]);
		$mapper->expects($this->once())->method('actionDistribution')->with($this->identicalTo($scope))->willReturn(['actions' => []]);
		$mapper->expects($this->once())->method('mostActiveObjects')->with($this->identicalTo($scope))->willReturn(['objects' => []]);

		$this->assertSame(
			[
				'totals'             => ['total' => 7, 'size' => 120],
				'actionChart'        => ['labels' => ['2026-01-02']],
				'actionDistribution' => ['actions' => []],
				'mostActiveObjects'  => ['objects' => []],
			],
			$mapper->statistics($scope)
		);
	}//end testStatisticsKeysEachPartAsItsOwnMethodReturnsIt()

	public function testStatisticsFailSoftAsEachPartDoes(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \Exception('database down'));
		$mapper = new AuditTrailMapper(
			$db,
			new AuditTrailMapperServices($this->createMock(ContainerInterface::class), new NullLogger(), $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);
		$scope = new AuditStatisticsScope();

		$this->assertSame(
			[
				'totals'             => $mapper->statisticsTotals($scope),
				'actionChart'        => $mapper->actionChartData($scope),
				'actionDistribution' => $mapper->actionDistribution($scope),
				'mostActiveObjects'  => $mapper->mostActiveObjects($scope),
			],
			$mapper->statistics($scope)
		);
	}//end testStatisticsFailSoftAsEachPartDoes()
}//end class
