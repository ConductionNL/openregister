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
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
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
			reader: new ReportRowReader(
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
}
