<?php

/**
 * ReportExpressionSum: SUMEXPR sums a per-object expression with the caller's rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportExpressionSumTest extends TestCase {
	private RegisterMapperInterface&MockObject $registers;
	private SchemaMapperInterface&MockObject $schemas;
	private ObjectOperationsInterface&MockObject $objects;
	private PermissionHandlerInterface&MockObject $permissions;
	private PropertyRbacHandlerInterface&MockObject $propertyRbac;

	/** @var list<array<string, mixed>> */
	private array $queries = [];

	protected function setUp(): void {
		$register = new Register();
		$register->setId(4);
		$register->setSlug('zaken');
		$register->setSchemas([12]);
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('meldingen');

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->registers->method('find')->willReturn($register);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('findBySlugInIds')->willReturn($schema);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->propertyRbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->propertyRbac->method('couldReadProperty')->willReturnCallback(
			static fn (Schema $schema, string $property): bool => $property !== 'salaris'
		);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('buildSearchQuery')->willReturnCallback(
			function (array $requestParams): array {
				$this->queries[] = $requestParams;
				return $requestParams;
			}
		);
	}

	private function service(): ReportExpressionSum {
		return new ReportExpressionSum(
			rows: new ReportRowReader(
				registers: $this->registers,
				schemas: $this->schemas,
				objects: $this->objects,
				guard: new \OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard(
					permissions: new \OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck($this->permissions),
					propertyRbac: new \OCA\OpenRegister\Service\Rbac\PropertyReadRules($this->propertyRbac)
				)
			)
		);
	}

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []);
	}

	private static function call(string $expression): array {
		return [
			'filter' => ['status' => 'approved'],
			'args' => ['expression' => ReportObjectExpression::of($expression)],
			'period' => new ReportPeriod(from: '2026-01-01', to: '2026-12-31'),
		];
	}

	/**
	 * The WPM commuting kilometres: distance x days per week x months active x 214 / 60, summed.
	 */
	public function testTheCommutingKilometresAreSummedOverTheObjects(): void {
		$this->objects->expects($this->once())->method('searchObjectsPaginated')
			->with($this->anything(), true, true)
			->willReturn([
				'total' => 4,
				'results' => [
					['distanceKmOneWay' => 30, 'daysPerWeek' => 5, 'startDate' => '2026-07-01', 'endDate' => null],
					['distanceKmOneWay' => '12', 'daysPerWeek' => 3, 'startDate' => '2025-03-01', 'endDate' => ''],
					['distanceKmOneWay' => 40, 'daysPerWeek' => 4, 'startDate' => '2020-01-01', 'endDate' => '2025-12-31'],
					['daysPerWeek' => 4, 'startDate' => '2026-01-01'],
				],
			]);

		$sum = $this->service()->sum(
			source: self::source(),
			call: self::call('distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60')
		);

		// 30*5*6*214/60 = 3210; 12*3*12*214/60 = 1540.8; the third ended before 2026 (0); the fourth has no distance.
		$this->assertEqualsWithDelta(4750.8, $sum, 0.0001);
		$this->assertSame('approved', $this->queries[0]['status']);
	}

	public function testNoObjectWithAValueHasNoValue(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 1, 'results' => [['distanceKmOneWay' => 'far', 'daysPerWeek' => 3]]]);

		$this->assertNull($this->service()->sum(source: self::source(), call: self::call('distanceKmOneWay * daysPerWeek')));
	}

	public function testAFieldTheCallerMayNotReadRefusesTheMetric(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');

		$this->expectException(NotAuthorizedException::class);
		$this->service()->sum(source: self::source(), call: self::call('salaris * 12'));
	}

	private const TRIPS = [
		['transportMode' => 'car', 'fuelType' => 'petrol', 'distanceKmOneWay' => 30, 'daysPerWeek' => 5, 'startDate' => '2026-07-01', 'endDate' => null],
		['transportMode' => 'car', 'fuelType' => 'petrol', 'distanceKmOneWay' => 10, 'daysPerWeek' => 2, 'startDate' => null, 'endDate' => null],
		[
			'transportMode' => 'car', 'fuelType' => 'electric', 'distanceKmOneWay' => 12, 'daysPerWeek' => 3,
			'startDate' => '2025-03-01', 'endDate' => '',
		],
		[
			'transportMode' => 'bike', 'fuelType' => null, 'distanceKmOneWay' => 6, 'daysPerWeek' => 5,
			'startDate' => '2026-01-01', 'endDate' => '2026-06-30',
		],
		['transportMode' => 'bike', 'fuelType' => null, 'daysPerWeek' => 5, 'startDate' => '2026-01-01'],
	];

	private const COMMUTE = 'distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60';

	/**
	 * Each value is one employee's yearly kilometres, as humaniq's TravelAllowanceCalculator computes them.
	 *
	 * @param int $distance The one-way distance in km.
	 * @param int $days     The days per week.
	 * @param int $months   The months of the year commuted.
	 */
	private static function commute(int $distance, int $days, int $months): float {
		return ($distance * $days * $months * 214 / 60);
	}

	public function testTheSumIsGroupedByOneField(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 5, 'results' => self::TRIPS]);

		$result = $this->service()->grouped(source: self::source(), call: self::call(self::COMMUTE) + ['groupBy' => ['transportMode']]);

		$this->assertSame(['car', 'bike'], array_column($result['groups'], 'key'));
		$car = self::commute(30, 5, 6) + self::commute(10, 2, 12) + self::commute(12, 3, 12);
		$this->assertEqualsWithDelta($car, $result['groups'][0]['value'], 0.0001);
		// The bike without a distance adds nothing.
		$this->assertEqualsWithDelta(self::commute(6, 5, 6), $result['groups'][1]['value'], 0.0001);
	}

	public function testAGroupKeyIsTextJsonForABooleanOrListAndNullWhenEmpty(): void {
		$rows = [
			['daysPerWeek' => 1, 'flag' => true],
			['daysPerWeek' => 2, 'flag' => ['a', 'b']],
			['daysPerWeek' => 3, 'flag' => ''],
			['daysPerWeek' => 4, 'flag' => 7],
		];
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 4, 'results' => $rows]);

		$result = $this->service()->grouped(source: self::source(), call: self::call('daysPerWeek') + ['groupBy' => ['flag']]);

		$this->assertSame(['true', '["a","b"]', null, '7'], array_column($result['groups'], 'key'));
	}

	public function testAGroupedExpressionSectionIsOrderedAndCutAsItAsks(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 5, 'results' => self::TRIPS]);
		$section = [
			'type' => 'grouped', 'groupBy' => 'transportMode', 'metric' => 'sumexpr', 'expression' => self::COMMUTE,
			'orderBy' => 'value', 'direction' => 'asc', 'limit' => 1,
		];

		$source = self::source()->inPeriod(new ReportPeriod('2026-01-01', '2026-12-31'));
		$data = (new ReportExpressionSection($this->service()))->data(['source' => $source, 'section' => $section, 'filter' => []]);

		$car = self::commute(30, 5, 6) + self::commute(10, 2, 12) + self::commute(12, 3, 12);
		$this->assertSame(['bike', 'other'], array_column($data['groups'], 'key'));
		$this->assertEqualsWithDelta(self::commute(6, 5, 6), $data['groups'][0]['value'], 0.0001);
		// The rest row sums the expression's sums.
		$this->assertEqualsWithDelta($car, $data['groups'][1]['value'], 0.0001);
		$this->assertTrue($data['groups'][1]['other']);
	}

	public function testWithoutAGroupingTheSumIsOneValue(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 0, 'results' => []]);

		$this->assertSame(['value' => 0.0], $this->service()->grouped(source: self::source(), call: self::call(self::COMMUTE)));
	}

	/**
	 * A pivot by transport mode and fuel type: each cell sums its own objects, and the totals are their own sums.
	 */
	public function testAPivotSectionSumsTheExpressionPerCell(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 5, 'results' => self::TRIPS]);
		$section = [
			'type' => 'grouped', 'key' => 'woonwerk', 'metric' => 'sumexpr', 'expression' => self::COMMUTE,
			'groupBy' => 'transportMode', 'columnBy' => 'fuelType',
		];

		$source = self::source()->inPeriod(new ReportPeriod('2026-01-01', '2026-12-31'));
		$data   = (new ReportExpressionSection($this->service()))->data(['source' => $source, 'section' => $section, 'filter' => ['status' => 'approved']]);

		$cells = [];
		foreach ($data['pivot']['cells'] as $cell) {
			$cells[$cell['row'].'/'.$cell['column']] = round($cell['value'], 2);
		}

		$this->assertSame(
			[
				'car/petrol' => round(self::commute(30, 5, 6) + self::commute(10, 2, 12), 2),
				'car/electric' => round(self::commute(12, 3, 12), 2),
				'bike/' => round(self::commute(6, 5, 6), 2),
			],
			$cells
		);
		$this->assertSame(['car', 'bike'], $data['pivot']['rows']);
		$this->assertSame('approved', $this->queries[0]['status']);
	}

	public function testATotalSectionIsOneSum(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 5, 'results' => self::TRIPS]);
		$section = ['type' => 'total', 'title' => 'Woon-werk', 'metric' => 'sumexpr', 'expression' => 'daysPerWeek'];

		$data = (new ReportExpressionSection($this->service()))->data(['source' => self::source(), 'section' => $section, 'filter' => []]);

		$this->assertSame([['key' => 'Woon-werk', 'value' => 20.0]], $data['groups']);
	}
}
