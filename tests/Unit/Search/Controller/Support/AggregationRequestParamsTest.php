<?php

/**
 * AggregationRequestParams: reading the aggregation endpoints' query parameters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the aggregation request parameter parsing (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Search\Controller\Support\AggregationRequestParams;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AggregationRequestParams.
 */
class AggregationRequestParamsTest extends TestCase {

	/**
	 * The params over a request carrying these parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return AggregationRequestParams
	 */
	private function params(array $params): AggregationRequestParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		return new AggregationRequestParams(request: $request);
	}

	/**
	 * A metrics[] array becomes metric entries; blank fields are null and non-arrays are dropped.
	 *
	 * @return void
	 */
	public function testMetricsArray(): void {
		$metrics = $this->params(['metrics' => [['metric' => 'sum', 'field' => 'amount'], 'junk', ['metric' => 'count', 'field' => '']]])->parseMetricsParam();
		$this->assertSame([['metric' => 'sum', 'field' => 'amount'], ['metric' => 'count', 'field' => null]], $metrics);
		$this->assertNull($this->params(['metrics' => ['junk']])->parseMetricsParam());
	}

	/**
	 * A comma list of two or more metrics shares the field, except count which takes none.
	 *
	 * @return void
	 */
	public function testMetricCommaList(): void {
		$this->assertSame(
			[['metric' => 'sum', 'field' => 'amount'], ['metric' => 'count', 'field' => null], ['metric' => 'avg', 'field' => 'amount']],
			$this->params(['metric' => 'sum, count,,avg', 'field' => 'amount'])->parseMetricsParam()
		);
	}

	/**
	 * A single metric, a comma list with one name, or nothing at all is not a metrics list.
	 *
	 * @return void
	 */
	public function testNoMetricsList(): void {
		$this->assertNull($this->params(['metric' => 'sum'])->parseMetricsParam());
		$this->assertNull($this->params(['metric' => 'sum,'])->parseMetricsParam());
		$this->assertNull($this->params(['metrics' => []])->parseMetricsParam());
		$this->assertNull($this->params([])->parseMetricsParam());
	}

	/**
	 * One group field is 'field', several are 'fields'; sort and a positive limit are passed on.
	 *
	 * @return void
	 */
	public function testGroupSpec(): void {
		$this->assertSame(['field' => 'status'], $this->params([])->groupSpec(['status']));
		$this->assertSame(
			['fields' => ['status', 'type'], 'sort' => 'desc', 'limit' => 5],
			$this->params(['sort' => 'desc', 'limit' => '5'])->groupSpec(['status', 'type'])
		);
		$this->assertSame(['field' => 's'], $this->params(['sort' => 'random', 'limit' => '0'])->groupSpec(['s']));
		$this->assertSame(['field' => 's'], $this->params(['limit' => '-3'])->groupSpec(['s']));
		$this->assertSame(['field' => 's'], $this->params(['limit' => ''])->groupSpec(['s']));
	}

	/**
	 * groupBy reads a comma string or an array, trimmed, without blanks or non-strings.
	 *
	 * @return void
	 */
	public function testParseGroupByParam(): void {
		$this->assertSame(['status', 'type'], $this->params(['groupBy' => ' status ,, type'])->parseGroupByParam());
		$this->assertSame(['a', 'b'], $this->params(['groupBy' => ['a', 7, ' ', ' b']])->parseGroupByParam());
		$this->assertSame([], $this->params([])->parseGroupByParam());
	}

	/**
	 * A period reads nested name[from]/name[to] or flat name_from/name_to, and needs both.
	 *
	 * @return void
	 */
	public function testPeriodParam(): void {
		$this->assertSame(
			['from' => '2026-01-01', 'to' => '2026-01-31'],
			$this->params(['period' => ['from' => ' 2026-01-01 ', 'to' => '2026-01-31']])->periodParam('period')
		);
		$this->assertSame(
			['from' => '2026-02-01', 'to' => '2026-02-28'],
			$this->params(['compare_from' => '2026-02-01', 'compare_to' => '2026-02-28'])->periodParam('compare')
		);
		$this->assertSame(
			['from' => '2026-03-01', 'to' => '2026-03-31'],
			$this->params(['p' => ['from' => '2026-03-01'], 'p_to' => '2026-03-31'])->periodParam('p')
		);
		$this->assertNull($this->params(['period' => ['from' => '2026-01-01']])->periodParam('period'));
		$this->assertNull($this->params(['period' => ['from' => '2026-01-01', 'to' => '  ']])->periodParam('period'));
		$this->assertNull($this->params(['period_from' => 5, 'period_to' => '2026-01-31'])->periodParam('period'));
	}

	/**
	 * A comparison reads the trimmed register and schema and both periods, and is null when any of them is missing.
	 *
	 * @return void
	 */
	public function testComparison(): void {
		$complete = [
			'register' => ' finance ',
			'schema'   => 'invoices',
			'period1'  => ['from' => '2026-01-01', 'to' => '2026-01-31'],
			'period2_from' => '2026-02-01',
			'period2_to'   => '2026-02-28',
		];
		$this->assertSame(
			[
				'register' => 'finance',
				'schema'   => 'invoices',
				'periods'  => [
					'period1' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
					'period2' => ['from' => '2026-02-01', 'to' => '2026-02-28'],
				],
			],
			$this->params($complete)->comparison()
		);
		$this->assertNull($this->params(array_merge($complete, ['register' => '  ']))->comparison());
		$this->assertNull($this->params(array_diff_key($complete, ['schema' => true]))->comparison());
		$this->assertNull($this->params(array_diff_key($complete, ['period2_to' => true]))->comparison());
		$this->assertNull($this->params(array_diff_key($complete, ['period1' => true]))->comparison());
	}

	/**
	 * The primary metric is the first of a list, else metric/field from the request (count by default).
	 *
	 * @return void
	 */
	public function testPrimaryMetric(): void {
		$list = [['metric' => 'sum', 'field' => 'a'], ['metric' => 'avg', 'field' => 'b']];
		$this->assertSame(['metric' => 'sum', 'field' => 'a'], $this->params([])->primaryMetric($list));
		$this->assertSame(['metric' => 'count', 'field' => null], $this->params([])->primaryMetric(null));
		$this->assertSame(['metric' => 'max', 'field' => 'b'], $this->params(['metric' => 'max', 'field' => 'b'])->primaryMetric(null));
		$this->assertSame(['metric' => 'max', 'field' => null], $this->params(['metric' => 'max', 'field' => ''])->primaryMetric(null));
	}

	/**
	 * Report entries are the list, or the primary metric alone with count losing its field.
	 *
	 * @return void
	 */
	public function testReportEntries(): void {
		$list = [['metric' => 'sum', 'field' => 'a']];
		$this->assertSame($list, $this->params([])->reportEntries($list));
		$this->assertSame([['metric' => 'count', 'field' => null]], $this->params(['field' => 'x'])->reportEntries(null));
		$this->assertSame([['metric' => 'sum', 'field' => 'x']], $this->params(['metric' => 'sum', 'field' => 'x'])->reportEntries(null));
	}

	/**
	 * The report field is the first non-empty string field among the entries.
	 *
	 * @return void
	 */
	public function testReportField(): void {
		$params = $this->params([]);
		$this->assertSame('b', $params->reportField([['field' => null], ['field' => ''], ['field' => 'b'], ['field' => 'c']]));
		$this->assertNull($params->reportField([['field' => null]]));
		$this->assertNull($params->reportField([]));
	}
}
