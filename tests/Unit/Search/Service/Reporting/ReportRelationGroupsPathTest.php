<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

class ReportRelationGroupsPathTest extends TestCase {
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'address' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]],
			'person' => ['type' => 'object', '$ref' => '#/components/schemas/person'],
			'title' => ['type' => 'string'],
		]);

		return $schema;
	}

	public function testANestedObjectPropertyIsNotARelationPath(): void {
		self::assertFalse(condition: ReportRelationGroups::groupsBy('address.city', self::schema()));
	}

	public function testAPropertyWithARefIsARelationPath(): void {
		self::assertTrue(condition: ReportRelationGroups::groupsBy('person.department', self::schema()));
	}

	public function testAPlainFieldAMetadataFieldAndAnUnknownPropertyAreNotRelationPaths(): void {
		self::assertFalse(condition: ReportRelationGroups::groupsBy('title', self::schema()));
		self::assertFalse(condition: ReportRelationGroups::groupsBy('@self.owner', self::schema()));
		self::assertFalse(condition: ReportRelationGroups::groupsBy('unknown.field', self::schema()));
	}

	public function testReadsPathLooksTheSourceSchemaUp(): void {
		$reader = $this->createMock(type: ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), self::schema()]);
		$groups = new ReportRelationGroups(reader: $reader, paths: $this->createMock(type: ReportRelationPaths::class));
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'r', 'schema' => 's']], section: []);

		self::assertTrue(condition: $groups->readsPath($source, 'person.department'));
		self::assertFalse(condition: $groups->readsPath($source, 'address.city'));
		self::assertFalse(condition: $groups->readsPath($source, 'title'));
	}
}
