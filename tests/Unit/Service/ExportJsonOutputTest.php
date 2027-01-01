<?php

/**
 * Export to JSON of a register with 100 objects produces valid, complete JSON.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportServiceAccess;
use OCA\OpenRegister\Service\Export\ExportServiceReaders;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExportService::class)]
#[CoversClass(ExportRequest::class)]
#[CoversClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\XmlObjectWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\SheetTitle::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceReaders::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportFilters::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceOutput::class)]
class ExportJsonOutputTest extends TestCase {

	/**
	 * Build an export service over a register of the given number of objects.
	 *
	 * @param int $count How many objects the register holds.
	 *
	 * @return ExportService The service over that register.
	 */
	private function serviceWith(int $count): ExportService {
		$objects = [];
		for ($i = 1; $i <= $count; $i++) {
			$object = new ObjectEntity();
			$object->setUuid('uuid-'.$i);
			$object->setObject(['title' => 'Zaak '.$i, 'number' => $i]);
			$objects[] = $object;
		}

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjects')->willReturnOnConsecutiveCalls($objects, []);

		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);

		return new ExportService(
			new ExportServiceReaders(
				$this->createMock(RegisterMapper::class),
				$objectService,
				$this->createMock(CacheHandler::class)
			),
			new ExportServiceAccess(
				$this->createMock(IGroupManager::class),
				$rbac,
				(new \ReflectionClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class))->newInstanceWithoutConstructor()
			)
		);
	}//end serviceWith()

	private function request(): ObjectExportRequest {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties(['title' => ['type' => 'string'], 'number' => ['type' => 'integer']]);

		return new ObjectExportRequest(schema: $schema, filters: []);
	}//end request()

	/**
	 * A register with 100 objects exports to valid JSON that holds every object.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-export-to-json-produces-valid-output
	 *
	 * @return void
	 */
	public function testAHundredObjectsExportAsValidJsonWithEveryObject(): void {
		$json = $this->serviceWith(100)->exportToJson(request: $this->request());

		$rows = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		$this->assertIsArray($rows);
		$this->assertCount(100, $rows);
		$this->assertSame('Zaak 1', $rows[0]['title']);
		$this->assertSame(100, $rows[99]['number']);
		$this->assertCount(100, array_unique(array_column($rows, 'title')));
	}//end testAHundredObjectsExportAsValidJsonWithEveryObject()

	/**
	 * A register with no objects exports to an empty JSON array, not an error.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-export-to-json-produces-valid-output
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterExportsAsAnEmptyJsonArray(): void {
		$json = $this->serviceWith(0)->exportToJson(request: $this->request());

		$this->assertSame([], json_decode($json, true, 512, JSON_THROW_ON_ERROR));
	}//end testAnEmptyRegisterExportsAsAnEmptyJsonArray()
}//end class
