<?php

/**
 * Characterisation tests for the request params of AggregationController's report and compare.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Search\Controller\AggregationController;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Controller\AggregationController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationReportSpec::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
class AggregationControllerReportParamsTest extends TestCase {

	private AggregationRunner&MockObject $runner;

	private IRequest&MockObject $request;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->runner  = $this->createMock(AggregationRunner::class);
	}//end setUp()

	private function makeController(): AggregationController {
		return new AggregationController(
			$this->request,
			new AggregationControllerServices($this->runner, $this->createMock(TimeseriesRequestValidator::class))
		);
	}//end makeController()

	/**
	 * @param array<string, mixed> $params
	 */
	private function stubParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $name, $default = null) use ($params) {
				return array_key_exists($name, $params) ? $params[$name] : $default;
			}
		);
		$this->request->method('getParams')->willReturn($params);
	}//end stubParams()

	public function testTheNestedPeriodSpellingWinsOverTheFlatOneAndIsTrimmed(): void {
		$this->stubParams(
			[
				'register' => 'zaken',
				'schema' => 'meldingen',
				'period1' => ['from' => ' 2026-01-01 ', 'to' => '2026-01-31'],
				'period1_from' => '2020-01-01',
				'period1_to' => '2020-01-31',
				'period2' => ['from' => '2025-01-01'],
				'period2_to' => '2025-01-31',
			]
		);
		$filters = [];
		$this->runner->expects($this->exactly(2))->method('runAdhocByRef')->willReturnCallback(
			function (string $reg, string $sch, AggregationQuery $query) use (&$filters) {
				$filters[] = $query->filter['_created'];
				return ['value' => 1];
			}
		);

		$data = $this->makeController()->compare()->getData();

		$this->assertSame(['from' => '2026-01-01', 'to' => '2026-01-31'], array_intersect_key($data['period1'], ['from' => 1, 'to' => 1]));
		$this->assertSame(['from' => '2025-01-01', 'to' => '2025-01-31'], array_intersect_key($data['period2'], ['from' => 1, 'to' => 1]));
		$this->assertSame('2026-01-01', $filters[0]['gte']);
	}//end testTheNestedPeriodSpellingWinsOverTheFlatOneAndIsTrimmed()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function missingPeriodProvider(): array {
		return [
			'blank nested bound' => [['period1' => ['from' => '', 'to' => '2026-01-31'], 'period1_from' => '2026-01-01']],
			'whitespace flat bound' => [['period1_from' => '  ', 'period1_to' => '2026-01-31']],
			'non-string bound' => [['period1_from' => ['x'], 'period1_to' => '2026-01-31']],
			'no register' => [['register' => '', 'period1_from' => '2026-01-01', 'period1_to' => '2026-01-31']],
		];
	}//end missingPeriodProvider()

	/**
	 * @param array<string, mixed> $period1
	 */
	#[DataProvider('missingPeriodProvider')]
	public function testAMissingBoundOrReferenceIsA400AndNeverRuns(array $period1): void {
		$this->stubParams(
			array_merge(
				['register' => 'zaken', 'schema' => 'meldingen', 'period2_from' => '2025-01-01', 'period2_to' => '2025-01-31'],
				$period1
			)
		);
		$this->runner->expects($this->never())->method('runAdhocByRef');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->makeController()->compare()->getStatus());
	}//end testAMissingBoundOrReferenceIsA400AndNeverRuns()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function groupSpecProvider(): array {
		return [
			'sort and limit carried' => [['sort' => 'asc', 'limit' => '3'], ['field' => 'status', 'sort' => 'asc', 'limit' => 3]],
			'unknown sort dropped' => [['sort' => 'up'], ['field' => 'status']],
			'zero limit dropped' => [['limit' => '0'], ['field' => 'status']],
			'negative limit dropped' => [['limit' => -2], ['field' => 'status']],
			'blank limit dropped' => [['limit' => ''], ['field' => 'status']],
			'two fields cross-tab' => [['groupBy' => 'status,type', 'sort' => 'desc'], ['fields' => ['status', 'type'], 'sort' => 'desc']],
		];
	}//end groupSpecProvider()

	/**
	 * @param array<string, mixed> $params
	 * @param array<string, mixed> $expected
	 */
	#[DataProvider('groupSpecProvider')]
	public function testTheGroupSpecCarriesOnlyAValidSortAndAPositiveLimit(array $params, array $expected): void {
		$this->stubParams(array_merge(['groupBy' => 'status', 'metric' => 'count'], $params));
		$captured = null;
		$this->runner->method('runAdhocByRef')->willReturnCallback(
			function (string $reg, string $sch, AggregationQuery $query) use (&$captured) {
				$captured = $query;
				return ['groups' => []];
			}
		);

		$this->makeController()->report('zaken', 'meldingen');

		$this->assertNotNull($captured);
		$this->assertSame($expected, $captured->groupBy);
	}//end testTheGroupSpecCarriesOnlyAValidSortAndAPositiveLimit()

	public function testAMetricsListSkipsEntriesThatAreNotArrays(): void {
		$this->stubParams(
			[
				'groupBy' => 'status',
				'metrics' => ['count', ['metric' => 'count'], ['metric' => 'sum', 'field' => 'bedrag']],
			]
		);
		$this->runner->method('runAdhocByRef')->willReturn(['groups' => []]);

		$data = $this->makeController()->report('zaken', 'meldingen')->getData();

		$this->assertSame('count,sum', $data['metric']);
		$this->assertSame('bedrag', $data['field']);
	}//end testAMetricsListSkipsEntriesThatAreNotArrays()
}//end class
