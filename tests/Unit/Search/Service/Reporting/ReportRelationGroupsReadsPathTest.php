<?php

/**
 * Unit tests for which grouped sections take the relation-path route.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

class ReportRelationGroupsReadsPathTest extends TestCase {
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'address' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]],
			'person'  => ['type' => 'object', '$ref' => '#/components/schemas/person'],
			'blank'   => ['type' => 'object', '$ref' => ' '],
			'title'   => ['type' => 'string'],
		]);

		return $schema;
	}

	public function testANestedObjectPropertyIsNotARelationPath(): void {
		self::assertFalse(ReportRelationGroups::groupsBy('address.city', self::schema()));
	}

	public function testAPropertyWithARefIsARelationPath(): void {
		self::assertTrue(ReportRelationGroups::groupsBy('person.department', self::schema()));
	}

	public function testABlankRefIsNotARelationPath(): void {
		self::assertFalse(ReportRelationGroups::groupsBy('blank.name', self::schema()));
	}

	public function testAnUnknownPropertyAndAPlainFieldAreNotRelationPaths(): void {
		self::assertFalse(ReportRelationGroups::groupsBy('ghost.name', self::schema()));
		self::assertFalse(ReportRelationGroups::groupsBy('title', self::schema()));
	}

	public function testReadsPathReadsTheSchemaOfTheSectionsSource(): void {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);
		$reader = $this->createMock(ReportRowReader::class);
		$reader->expects($this->exactly(2))->method('pair')->with('r', 's')->willReturn([new Register(), self::schema()]);
		$groups = new ReportRelationGroups($reader, $this->createMock(ReportRelationPaths::class));

		self::assertTrue($groups->readsPath($source, 'person.department'));
		self::assertFalse($groups->readsPath($source, 'address.city'));
	}
}
