<?php

/**
 * Unit tests for `CrossRegisterReportController::aggregate()`, the
 * aggregation across registers at `/api/reports/aggregate`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\CrossRegisterReportController;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\CrossRegisterReport;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Controller\CrossRegisterReportController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class CrossRegisterReportControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private CrossRegisterReport&MockObject $report;

	private AggregationRunnerInterface&MockObject $runner;

	private TimeseriesRequestValidator&MockObject $validator;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->report = $this->createMock(CrossRegisterReport::class);
		$this->runner = $this->createMock(AggregationRunnerInterface::class);
		$this->validator = $this->createMock(TimeseriesRequestValidator::class);
	}//end setUp()

	private function controller(): CrossRegisterReportController {
		return new CrossRegisterReportController(
			$this->request,
			$this->report,
			new AggregationControllerServices(runner: $this->runner, validator: $this->validator)
		);
	}//end controller()

	/**
	 * @param array<string, mixed> $params The request parameters.
	 */
	private function stubParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => ($params[$name] ?? $default)
		);
	}//end stubParams()

	/**
	 * A constraint on the query the controller hands to the report.
	 *
	 * @param string      $metric The expected metric.
	 * @param string|null $field  The expected field.
	 *
	 * @return \PHPUnit\Framework\Constraint\Callback<mixed>
	 */
	private function queryOf(string $metric, ?string $field): \PHPUnit\Framework\Constraint\Callback {
		return $this->callback(
			static fn ($query): bool => $query instanceof AggregationQuery && $query->metric === $metric && $query->field === $field
		);
	}//end queryOf()

	public function testWithoutARegisterItCountsAcrossAllRegisters(): void {
		$this->stubParams([]);
		$this->report->expects($this->once())->method('totals')->with($this->queryOf('count', null), [])->willReturn(
			['total' => 15000, 'byRegister' => [['register' => 'zaken', 'count' => 8000], ['register' => 'klanten', 'count' => 7000]]]
		);

		$response = $this->controller()->aggregate();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'total' => 15000,
				'byRegister' => [['register' => 'zaken', 'count' => 8000], ['register' => 'klanten', 'count' => 7000]],
				'metric' => 'count',
				'field' => null,
			],
			$response->getData()
		);
	}//end testWithoutARegisterItCountsAcrossAllRegisters()

	public function testRegistersAndFieldArePassedOn(): void {
		$this->stubParams(['metric' => 'SUM', 'field' => 'bedrag', 'registers' => 'zaken, klanten,']);
		$this->report->expects($this->once())->method('totals')
			->with($this->queryOf('sum', 'bedrag'), ['zaken', 'klanten'])
			->willReturn(['total' => 3, 'byRegister' => []]);

		$response = $this->controller()->aggregate();

		$this->assertSame('bedrag', $response->getData()['field']);
		$this->assertSame('sum', $response->getData()['metric']);
	}//end testRegistersAndFieldArePassedOn()

	public function testABlankMetricCounts(): void {
		$this->stubParams(['metric' => '  ']);
		$this->report->expects($this->once())->method('totals')->with($this->queryOf('count', null), [])->willReturn(['total' => 2, 'byRegister' => []]);

		$this->assertSame('count', $this->controller()->aggregate()->getData()['metric']);
	}//end testABlankMetricCounts()

	public function testAnInvalidMetricIsABadRequest(): void {
		$this->stubParams(['metric' => 'avg', 'field' => 'bedrag']);
		$this->report->method('totals')->willThrowException(new \InvalidArgumentException('avg cannot be combined'));

		$response = $this->controller()->aggregate();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'avg cannot be combined'], $response->getData());
	}//end testAnInvalidMetricIsABadRequest()

	public function testAMonthlySeriesValidatesEachPairOnItsOwnSchema(): void {
		$this->stubParams(
			['registers' => 'zaken,klanten', 'groupBy' => '@self.created', 'interval' => 'month', 'from' => '2026-01-01', 'to' => '2026-04-01']
		);
		$schema = new Schema();
		$query = AggregationQuery::create(metric: 'count');
		$this->runner->expects($this->once())->method('findSchema')->with('20', '2')->willReturn($schema);
		$this->validator->expects($this->once())->method('validate')->with(
			[
				'field' => '_created',
				'interval' => 'month',
				'from' => '2026-01-01',
				'to' => '2026-04-01',
				'metric' => 'count',
				'metricField' => null,
				'filter' => [],
				'cumulative' => false,
			],
			$schema
		)->willReturn($query);
		$this->report->expects($this->once())->method('series')->willReturnCallback(
			function (array $registerRefs, string $gap, array $range, callable $queryFor) use ($query): array {
				$this->assertSame(['zaken', 'klanten'], $registerRefs);
				$this->assertSame('month', $gap);
				$this->assertSame(['from' => '2026-01-01', 'to' => '2026-04-01'], $range);
				$this->assertSame($query, $queryFor('2', '20'));
				return ['labels' => ['2026-01'], 'series' => [['name' => 'zaken', 'data' => [100]]]];
			}
		);

		$response = $this->controller()->aggregate();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['labels' => ['2026-01'], 'series' => [['name' => 'zaken', 'data' => [100]]], 'metric' => 'count', 'interval' => 'month'],
			$response->getData()
		);
	}//end testAMonthlySeriesValidatesEachPairOnItsOwnSchema()

	public function testASeriesWithoutARangeCoversTheLastTwelveBuckets(): void {
		$this->stubParams(['interval' => 'month']);
		$this->report->expects($this->once())->method('series')->willReturnCallback(
			function (array $registerRefs, string $gap, array $range): array {
				$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-01T00:00:00Z$/', $range['from']);
				$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-01T00:00:00Z$/', $range['to']);
				return ['labels' => [], 'series' => []];
			}
		);

		$this->assertSame(Http::STATUS_OK, $this->controller()->aggregate()->getStatus());
	}//end testASeriesWithoutARangeCoversTheLastTwelveBuckets()

	public function testASeriesWithOnlyAFromKeepsTheGivenRange(): void {
		$this->stubParams(['interval' => 'day', 'from' => ' 2026-03-01 ']);
		$this->report->expects($this->once())->method('series')->willReturnCallback(
			function (array $registerRefs, string $gap, array $range): array {
				$this->assertSame([], $registerRefs);
				$this->assertSame('day', $gap);
				$this->assertSame(['from' => '2026-03-01', 'to' => ''], $range);
				return ['labels' => [], 'series' => []];
			}
		);

		$this->assertSame(
			['labels' => [], 'series' => [], 'metric' => 'count', 'interval' => 'day'],
			$this->controller()->aggregate()->getData()
		);
	}//end testASeriesWithOnlyAFromKeepsTheGivenRange()

	public function testASeriesOfAnotherMetricOrAnUnknownIntervalIsRefused(): void {
		$this->report->expects($this->never())->method('series');

		$this->stubParams(['interval' => 'month', 'metric' => 'sum', 'field' => 'bedrag']);
		$sum = $this->controller()->aggregate();

		$this->request = $this->createMock(IRequest::class);
		$this->stubParams(['interval' => 'fortnight']);
		$fortnight = $this->controller()->aggregate();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $sum->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $fortnight->getStatus());
		$this->assertSame(['error' => 'a cross-register time series counts objects; use metric=count'], $sum->getData());
		$this->assertSame(['error' => '`interval` must be one of: hour, day, week, month, quarter, year'], $fortnight->getData());
	}//end testASeriesOfAnotherMetricOrAnUnknownIntervalIsRefused()
}//end class
