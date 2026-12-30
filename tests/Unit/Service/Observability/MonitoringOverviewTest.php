<?php

/**
 * The figures of the admin Monitoring tab (production-observability, "Dashboard widget links to detailed metrics").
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
use OCA\OpenRegister\Controller\MonitoringController;
use OCA\OpenRegister\Service\Observability\MonitoringOverview;
use OCA\OpenRegister\Service\Observability\MonitoringTotals;
use OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider;
use OCA\OpenRegister\Service\Observability\RequestAlertEvaluator;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Observability\MonitoringOverview::class)]
#[CoversClass(\OCA\OpenRegister\Controller\MonitoringController::class)]
#[CoversClass(\OCA\OpenRegister\Service\Observability\MonitoringTotals::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
final class MonitoringOverviewTest extends TestCase {

	/**
	 * Whether every source throws.
	 *
	 * @var bool
	 */
	private bool $broken = false;

	/**
	 * The app config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	public function testTheSummaryCarriesTheWindowThresholdsTotalsAndMetricsAccess(): void {
		$this->config = [
			'metrics_api_token' => 's3cret-token',
			'metrics_allowed_ips' => '10.0.0.0/8, 192.168.1.0/24,,',
		];

		$summary = $this->overview()->summary();

		$this->assertSame(['minutes' => 5, 'requests' => 1840, 'errors' => 3, 'averageMs' => 84], $summary['window']);
		$this->assertSame(['threshold' => 5, 'exceeded' => false], $summary['alerts']['errorRate']);
		$this->assertSame(['threshold' => null, 'exceeded' => true], $summary['alerts']['responseTime']);
		$this->assertSame(['objects' => 48211, 'registers' => 12, 'schemas' => 57], $summary['totals']);
		$this->assertSame(['tokenSet' => true, 'allowedRanges' => 2], $summary['metrics']);
		$this->assertStringNotContainsString('s3cret-token', (string) json_encode($summary), 'the token itself is never returned');
	}//end testTheSummaryCarriesTheWindowThresholdsTotalsAndMetricsAccess()

	public function testWithoutMetricsAccessConfiguredNothingIsSet(): void {
		$summary = $this->overview()->summary();

		$this->assertSame(['tokenSet' => false, 'allowedRanges' => 0], $summary['metrics']);
	}//end testWithoutMetricsAccessConfiguredNothingIsSet()

	public function testAFigureThatCannotBeReadIsNullAndLoggedNeverThrown(): void {
		$this->broken = true;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(5))->method('warning');

		$summary = $this->overview(logger: $logger)->summary();

		$this->assertNull($summary['window']);
		$this->assertSame(['threshold' => null, 'exceeded' => false], $summary['alerts']['errorRate']);
		$this->assertSame(['threshold' => null, 'exceeded' => false], $summary['alerts']['responseTime']);
		$this->assertSame(['objects' => null, 'registers' => null, 'schemas' => null], $summary['totals']);
		$this->assertSame(['tokenSet' => false, 'allowedRanges' => 0], $summary['metrics']);
	}//end testAFigureThatCannotBeReadIsNullAndLoggedNeverThrown()

	public function testTheControllerAnswersTheSummary(): void {
		$controller = new MonitoringController(request: $this->createMock(IRequest::class), overview: $this->overview());

		$response = $controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(1840, $response->getData()['window']['requests']);
	}//end testTheControllerAnswersTheSummary()

	private function overview(?LoggerInterface $logger = null): MonitoringOverview {
		$objects = $this->createMock(ObjectCountMetricsProvider::class);
		$alerts  = $this->createMock(RequestAlertEvaluator::class);
		$config  = $this->createMock(IAppConfig::class);

		if ($this->broken === true) {
			$objects->method('metrics')->willThrowException(new RuntimeException('db down'));
			$alerts->method('lastWindow')->willThrowException(new RuntimeException('apcu gone'));
			$alerts->method('thresholds')->willThrowException(new RuntimeException('config gone'));
			$config->method('getValueString')->willThrowException(new RuntimeException('config gone'));
		} else {
			$objects->method('metrics')->willReturn(
				[
					new MetricSample(
						name: 'objects_total',
						type: 'gauge',
						help: 'h',
						samples: [['labels' => ['register' => 'a'], 'value' => 48000], ['labels' => ['register' => 'b'], 'value' => 211]]
					),
				]
			);
			$alerts->method('lastWindow')->willReturn(['minutes' => 5, 'requests' => 1840, 'errors' => 3, 'averageMs' => 84]);
			$alerts->method('thresholds')->willReturn(['errorRatePercent' => 5, 'responseTimeP95Ms' => null]);
			$alerts->method('outcomes')->willReturn(['errorRateExceeded' => false, 'responseTimeExceeded' => true]);
			$config->method('getValueString')->willReturnCallback(
				fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default
			);
		}

		return new MonitoringOverview(
			totals: new MonitoringTotals(db: $this->db(), objects: $objects),
			alerts: $alerts,
			appConfig: $config,
			logger: $logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end overview()

	private function db(): IDBConnection {
		$rows = ['openregister_registers' => 12, 'openregister_schemas' => 57];
		$db   = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use ($rows): IQueryBuilder {
				$table = '';
				$func  = $this->createMock(IFunctionBuilder::class);
				$func->method('count')->willReturn($this->createMock(IQueryFunction::class));
				$qb = $this->createMock(IQueryBuilder::class);
				$qb->method('func')->willReturn($func);
				$qb->method('select')->willReturnSelf();
				$qb->method('from')->willReturnCallback(
					function (string $from) use (&$table, $qb): IQueryBuilder {
						$table = $from;
						return $qb;
					}
				);
				$qb->method('executeQuery')->willReturnCallback(
					function () use (&$table, $rows): IResult {
						if ($this->broken === true || isset($rows[$table]) === false) {
							throw new RuntimeException('no table');
						}

						$result = $this->createMock(IResult::class);
						$result->method('fetchOne')->willReturn((string) $rows[$table]);
						return $result;
					}
				);
				return $qb;
			}
		);

		return $db;
	}//end db()
}//end class
