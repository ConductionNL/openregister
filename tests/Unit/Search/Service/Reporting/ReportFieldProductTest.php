<?php

/**
 * ReportFieldProduct: SUMPRODUCT sums a per-object product of two number fields with the caller's rights.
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
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportFieldProductTest extends TestCase {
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
			static fn (Schema $schema, string $property): bool => $property !== 'geheim'
		);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('buildSearchQuery')->willReturnCallback(
			function (array $requestParams): array {
				$this->queries[] = $requestParams;
				return $requestParams;
			}
		);
	}

	private function service(): ReportFieldProduct {
		return new ReportFieldProduct(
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

	public function testTheProductOfTwoFieldsIsSummedWithTheCallersRights(): void {
		$this->objects->expects($this->once())->method('searchObjectsPaginated')
			->with($this->anything(), true, true)
			->willReturn([
				'total' => 3,
				'results' => [
					['position' => 2, 'impressions' => 10],
					['position' => '8', 'impressions' => 30],
					['position' => 5],
				],
			]);

		$sum = $this->service()->sum(source: self::source(), call: ['filter' => ['query' => 'nextcloud'], 'args' => ['factors' => ['position', 'impressions']]]);

		// 2 * 10 + 8 * 30; the object without impressions adds nothing.
		$this->assertEqualsWithDelta(260.0, $sum, 0.0001);
		$this->assertSame('nextcloud', $this->queries[0]['query']);
	}

	public function testNoObjectWithBothNumbersHasNoValue(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn(['total' => 1, 'results' => [['position' => 'top', 'impressions' => 3]]]);

		$this->assertNull($this->service()->sum(source: self::source(), call: ['filter' => [], 'args' => ['factors' => ['position', 'impressions']]]));
	}

	public function testAPropertyTheCallerMayNotReadRefusesTheMetric(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('geheim');

		$this->service()->sum(source: self::source(), call: ['filter' => [], 'args' => ['factors' => ['position', 'geheim']]]);
	}

	public function testAnUnreadableSchemaRefusesTheMetric(): void {
		$this->permissions->method('checkPermission')->willThrowException(new NotAuthorizedException('no'));
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);

		$this->service()->sum(source: self::source(), call: ['filter' => [], 'args' => ['factors' => ['position', 'impressions']]]);
	}

	public function testTheProductIsSummedPerGroupWithTheCallersRights(): void {
		$this->objects->expects($this->once())->method('searchObjectsPaginated')
			->with($this->anything(), true, true)
			->willReturn([
				'total' => 4,
				'results' => [
					['query' => 'a', 'position' => 2, 'impressions' => 10],
					['query' => 'a', 'position' => '8', 'impressions' => 30],
					['query' => 'b', 'position' => 4, 'impressions' => 5],
					['query' => 'c', 'position' => 5],
				],
			]);

		$sums = $this->service()->sumByGroup(
			source: self::source(),
			call: ['filter' => ['query' => 'nextcloud'], 'args' => ['factors' => ['position', 'impressions']], 'groupBy' => 'query']
		);

		// 2 * 10 + 8 * 30 for a, 4 * 5 for b; c has no impressions, so its group is listed at 0.
		$this->assertEqualsWithDelta(['a' => 260.0, 'b' => 20.0, 'c' => 0.0], $sums, 0.0001);
		$this->assertSame('nextcloud', $this->queries[0]['query']);
	}

	public function testAGroupFieldTheCallerMayNotReadRefusesTheGroupedProduct(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('geheim');

		$this->service()->sumByGroup(
			source: self::source(),
			call: ['filter' => [], 'args' => ['factors' => ['position', 'impressions']], 'groupBy' => 'geheim']
		);
	}

	public function testAnUnreadableSchemaRefusesTheGroupedProduct(): void {
		$this->permissions->method('checkPermission')->willThrowException(new NotAuthorizedException('no'));
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);

		$this->service()->sumByGroup(
			source: self::source(),
			call: ['filter' => [], 'args' => ['factors' => ['position', 'impressions']], 'groupBy' => 'query']
		);
	}
}//end class
