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
		self::assertFalse(ReportRelationGroups::groupsBy('address.city', self::schema()));
	}

	public function testAPropertyWithARefIsARelationPath(): void {
		self::assertTrue(ReportRelationGroups::groupsBy('person.department', self::schema()));
	}

	public function testAPlainFieldAMetadataFieldAndAnUnknownPropertyAreNotRelationPaths(): void {
		self::assertFalse(ReportRelationGroups::groupsBy('title', self::schema()));
		self::assertFalse(ReportRelationGroups::groupsBy('@self.owner', self::schema()));
		self::assertFalse(ReportRelationGroups::groupsBy('unknown.field', self::schema()));
	}

	public function testReadsPathLooksTheSourceSchemaUp(): void {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), self::schema()]);
		$groups = new ReportRelationGroups($reader, $this->createMock(ReportRelationPaths::class));
		$source = new ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);

		self::assertTrue($groups->readsPath($source, 'person.department'));
		self::assertFalse($groups->readsPath($source, 'address.city'));
		self::assertFalse($groups->readsPath($source, 'title'));
	}
}
