<?php

/**
 * ExportService accepts only stored Register and Schema rows behind the Kernel interfaces.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\StoredEntity;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportServiceAccess;
use OCA\OpenRegister\Service\Export\ExportServiceReaders;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;

#[CoversClass(ExportService::class)]
#[UsesClass(StoredEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceReaders::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceOutput::class)]
class ExportServiceStoredRowTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var ExportService
	 */
	private ExportService $service;

	/**
	 * Build the service over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = new ExportService(
			new ExportServiceReaders(
				registerMapper: $this->createMock(RegisterMapper::class),
				objectService: $this->createMock(ObjectService::class),
				cacheHandler: $this->createMock(CacheHandler::class)
			),
			new ExportServiceAccess(
				groupManager: $this->createMock(IGroupManager::class),
				propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
				reveal: (new \ReflectionClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class))->newInstanceWithoutConstructor()
			)
		);
	}//end setUp()

	/**
	 * The JSON export refuses a schema that is not a stored row.
	 *
	 * @return void
	 */
	public function testJsonExportRefusesAForeignSchema(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a stored Schema row is accepted here.');

		$this->service->exportToJson(request: new ObjectExportRequest(schema: $this->createMock(SchemaInterface::class)));
	}//end testJsonExportRefusesAForeignSchema()

	/**
	 * The JSON export refuses a register that is not a stored row.
	 *
	 * @return void
	 */
	public function testJsonExportRefusesAForeignRegister(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a stored Register row is accepted here.');

		$this->service->exportToJson(
			request: new ObjectExportRequest(register: $this->createMock(RegisterInterface::class), schema: new Schema()),
		);
	}//end testJsonExportRefusesAForeignRegister()

	/**
	 * The template spreadsheet refuses a schema that is not a stored row.
	 *
	 * @return void
	 */
	public function testTemplateSpreadsheetRefusesAForeignSchema(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a stored Schema row is accepted here.');

		$this->service->buildTemplateSpreadsheet(
			request: new ObjectExportRequest(schema: $this->createMock(SchemaInterface::class)),
		);
	}//end testTemplateSpreadsheetRefusesAForeignSchema()

	/**
	 * The template CSV refuses a schema that is not a stored row.
	 *
	 * @return void
	 */
	public function testTemplateCsvRefusesAForeignSchema(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a stored Schema row is accepted here.');

		$this->service->buildTemplateCsv(
			request: new ObjectExportRequest(schema: $this->createMock(SchemaInterface::class)),
		);
	}//end testTemplateCsvRefusesAForeignSchema()
}//end class
