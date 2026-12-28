<?php

/**
 * ReportNestedSums: a grouped section sums the numbers nested items or map entries carry, with the caller's rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-must-be-able-to-sum-the-counts-that-nested-items-carry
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
use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportNestedSums;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportNestedSumsTest extends TestCase {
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

	private function service(): ReportNestedSums {
		return new ReportNestedSums(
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

	public function testTheItemsOfAListOfObjectsAreSummedPerGroupWithTheCallersRights(): void {
		$this->objects->expects($this->once())->method('searchObjectsPaginated')
			->with($this->anything(), true, true)
			->willReturn([
				'total' => 3,
				'results' => [
					['pages' => [['path' => '/a', 'count' => 4], ['path' => '/b', 'count' => 1]]],
					['pages' => [['path' => '/b', 'count' => '2'], ['path' => '/c', 'count' => 3]]],
					['pages' => [['path' => '/a', 'count' => 6], ['path' => '/c'], ['count' => 9], 'bogus']],
				],
			]);

		$groups = $this->service()->groups(
			source: self::source(),
			call: [
				'section' => ['type' => 'grouped', 'items' => 'pages', 'groupBy' => 'path', 'metric' => 'sum', 'field' => 'count'],
				'filter' => ['query' => 'site'],
			]
		);

		// An item without a count or without a path, and a non-object item, add nothing.
		$this->assertSame([['key' => '/a', 'value' => 10], ['key' => '/b', 'value' => 3], ['key' => '/c', 'value' => 3]], $groups);
		$this->assertSame('site', $this->queries[0]['query']);
	}

	public function testTheEntriesOfAMapOfCountsAreSummedPerKey(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn([
			'total' => 3,
			'results' => [
				['devices' => ['desktop' => 12, 'mobile' => 7]],
				['devices' => ['desktop' => 3, 'tablet' => 1.5, 'unknown' => 'n/a']],
				['devices' => null],
			],
		]);

		$groups = $this->service()->groups(source: self::source(), call: ['section' => ['type' => 'grouped', 'entries' => 'devices', 'metric' => 'sum'], 'filter' => []]);

		$this->assertSame([['key' => 'desktop', 'value' => 15], ['key' => 'mobile', 'value' => 7], ['key' => 'tablet', 'value' => 1.5]], $groups);
	}

	public function testAPropertyTheCallerMayNotReadRefusesTheSection(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(NotAuthorizedException::class);

		$this->service()->groups(source: self::source(), call: ['section' => ['entries' => 'geheim'], 'filter' => []]);
	}

	public function testOnlyASectionNamingItemsOrEntriesApplies(): void {
		$this->assertTrue(ReportNestedSums::applies(section: ['items' => 'pages']));
		$this->assertTrue(ReportNestedSums::applies(section: ['entries' => 'devices']));
		$this->assertFalse(ReportNestedSums::applies(section: ['groupBy' => 'status']));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function malformedSections(): array {
		return [
			'both' => [['items' => 'pages', 'entries' => 'devices', 'groupBy' => 'path', 'field' => 'count'], 'not both'],
			'not sum' => [['entries' => 'devices', 'metric' => 'avg'], 'metric: "sum"'],
			'items without field' => [['items' => 'pages', 'groupBy' => 'path'], '`field`'],
			'items without groupBy' => [['items' => 'pages', 'field' => 'count'], '`groupBy`'],
			'empty entries' => [['entries' => ''], '`entries`'],
			'total section' => [['type' => 'total', 'entries' => 'devices'], 'grouped section'],
			'pivot' => [['entries' => 'devices', 'columnBy' => 'day'], 'without `columnBy`'],
			'items with currentValue' => [
				['items' => 'pages', 'groupBy' => 'path', 'field' => 'count', 'currentValue' => ['via' => 'zaak']],
				'`items` or `entries` cannot be combined with `currentValue`',
			],
			'entries with currentValue' => [['entries' => 'devices', 'currentValue' => []], 'cannot be combined with `currentValue`'],
			'items with statusHistory' => [
				['items' => 'pages', 'groupBy' => 'path', 'field' => 'count', 'statusHistory' => 'status'],
				'`items` or `entries` cannot be combined with `statusHistory`',
			],
			'entries with statusHistory' => [['entries' => 'devices', 'statusHistory' => ['field' => 'status']], 'cannot be combined with `statusHistory`'],
		];
	}

	/**
	 * @param array<string, mixed> $section The section.
	 * @param string               $message A part of the refusal.
	 */
	#[DataProvider('malformedSections')]
	public function testAMalformedSectionIsRefusedBeforeAnythingIsRead(array $section, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		ReportNestedSums::assertSection(section: $section, index: 2);
	}

	public function testAWellFormedOrUnrelatedSectionPasses(): void {
		ReportNestedSums::assertSection(section: ['items' => 'pages', 'groupBy' => 'path', 'field' => 'count'], index: 0);
		ReportNestedSums::assertSection(section: ['entries' => 'devices', 'metric' => 'sum'], index: 1);
		ReportNestedSums::assertSection(section: ['type' => 'total'], index: 2);
		$this->addToAssertionCount(1);
	}
}//end class
