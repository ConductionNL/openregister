<?php

/**
 * Direct tests for ExportService::templateSpreadsheetFor, templateCsvFor and spreadsheetFor, which no unit test
 * called by name: the import template is one header row in a sheet named after the schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportServiceAccess;
use OCA\OpenRegister\Service\Export\ExportServiceReaders;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SchemaProperty;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

final class ExportServiceTemplateForTest extends TestCase {

	private function service(): ExportService {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturnCallback(static fn (SchemaProperty $property): bool => $property->name !== 'salary');

		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjects')->willReturn([]);

		return new ExportService(
			new ExportServiceReaders(
				registerMapper: $this->createMock(RegisterMapper::class),
				objectService: $objects,
				cacheHandler: $this->createMock(CacheHandler::class)
			),
			new ExportServiceAccess(
				groupManager: $this->createMock(IGroupManager::class),
				propertyRbacHandler: $rbac,
				reveal: (new \ReflectionClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class))->newInstanceWithoutConstructor()
			)
		);
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('medewerker');
		$schema->setProperties([
			'naam' => ['type' => 'string'],
			'uuid' => ['type' => 'string'],
			'salary' => ['type' => 'number'],
			'notitie' => ['type' => 'string', 'hideOnCollection' => true],
			'intern' => ['type' => 'string', 'visible' => false],
			'afdeling' => ['type' => 'string'],
		]);

		return $schema;
	}

	public function testATemplateIsOneHeaderRowOfTheReadableColumns(): void {
		$spreadsheet = $this->service()->templateSpreadsheetFor(new ExportRequest(schema: $this->schema()));

		$this->assertSame(1, $spreadsheet->getSheetCount());
		$sheet = $spreadsheet->getSheet(0);
		$this->assertSame('medewerker', $sheet->getTitle());
		$this->assertSame([['id', 'naam', 'afdeling']], $sheet->toArray());
	}

	public function testATemplateCsvIsThatHeaderRowWithAByteOrderMark(): void {
		$this->assertSame("\u{FEFF}\"id\",\"naam\",\"afdeling\"\n", $this->service()->templateCsvFor(new ExportRequest(schema: $this->schema())));
	}

	public function testAnExportSpreadsheetOfOneSchemaHasItsOwnSheet(): void {
		$spreadsheet = $this->service()->spreadsheetFor(new ExportRequest(schema: $this->schema()));

		$this->assertSame(1, $spreadsheet->getSheetCount());
		$this->assertSame('medewerker', $spreadsheet->getSheet(0)->getTitle());
		$this->assertSame('id', $spreadsheet->getSheet(0)->getCell('A1')->getValue());
	}
}
