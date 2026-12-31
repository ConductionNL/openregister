<?php

/**
 * An export can leave out the properties a schema declares personal data (dossiq#5323).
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
use PHPUnit\Framework\Attributes\DataProvider;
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportFilters::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\ExportServiceOutput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Export\XmlNamedValue::class)]
class ExportServicePersonalDataTest extends TestCase {

	/**
	 * The service under test, over one case with a BSN and a name.
	 *
	 * @var ExportService
	 */
	private ExportService $service;

	protected function setUp(): void {
		$objectService = $this->createMock(ObjectService::class);
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setObject(['title' => 'Kapvergunning Lindelaan', 'bsn' => '999993653', 'naam' => 'Jan Jansen']);
		$objectService->method('searchObjects')->willReturn([$object]);

		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);

		$this->service = new ExportService(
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
	}//end setUp()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'bsn' => ['type' => 'string', 'x-openregister-personal' => true],
				'naam' => ['type' => 'string', 'x-openregister-personal' => true],
			]
		);

		return $schema;
	}//end schema()

	private function request(array $filters): ObjectExportRequest {
		return new ObjectExportRequest(schema: $this->schema(), filters: $filters);
	}//end request()

	public function testTheSchemaNamesItsPersonalProperties(): void {
		$this->assertSame(['bsn', 'naam'], $this->schema()->getPersonalProperties());
		$this->assertSame([], (new Schema())->getPersonalProperties());
	}//end testTheSchemaNamesItsPersonalProperties()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-without-personal-data
	 */
	public function testACsvExportKeepsPersonalColumnsUnlessAsked(): void {
		$csv = $this->service->exportToCsv(request: $this->request([]));
		$this->assertStringContainsString('bsn', $csv);
		$this->assertStringContainsString('Jan Jansen', $csv);
	}//end testACsvExportKeepsPersonalColumnsUnlessAsked()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-without-personal-data
	 */
	public function testACsvExportLeavesPersonalColumnsOut(): void {
		$csv = $this->service->exportToCsv(request: $this->request(['_excludePersonal' => 'true']));
		$this->assertStringContainsString('Kapvergunning Lindelaan', $csv);
		$this->assertStringNotContainsString('bsn', $csv);
		$this->assertStringNotContainsString('999993653', $csv);
		$this->assertStringNotContainsString('Jan Jansen', $csv);
	}//end testACsvExportLeavesPersonalColumnsOut()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-without-personal-data
	 */
	public function testAJsonExportLeavesPersonalKeysOut(): void {
		$rows = json_decode($this->service->exportToJson(request: $this->request(['_excludePersonal' => '1'])), true);
		$this->assertSame('Kapvergunning Lindelaan', $rows[0]['title']);
		$this->assertArrayNotHasKey('bsn', $rows[0]);
		$this->assertArrayNotHasKey('naam', $rows[0]);
	}//end testAJsonExportLeavesPersonalKeysOut()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-without-personal-data
	 */
	public function testAnXmlExportLeavesPersonalElementsOut(): void {
		$xml = $this->service->exportToXml(request: $this->request(['_excludePersonal' => true]));
		$this->assertStringContainsString('Kapvergunning Lindelaan', $xml);
		$this->assertStringNotContainsString('999993653', $xml);
	}//end testAnXmlExportLeavesPersonalElementsOut()

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function flagValues(): array {
		return [
			'absent' => [null, false],
			'false string' => ['false', false],
			'zero' => ['0', false],
			'true string' => ['true', true],
			'one' => ['1', true],
			'bool' => [true, true],
		];
	}//end flagValues()

	#[DataProvider('flagValues')]
	public function testTheFlagReadsAsABoolean(mixed $value, bool $expected): void {
		$filters = [];
		if ($value !== null) {
			$filters['_excludePersonal'] = $value;
		}

		$request = new ExportRequest(schema: $this->schema(), filters: $filters);
		$this->assertSame($expected, $request->leavesOutPersonalData());
	}//end testTheFlagReadsAsABoolean()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-without-personal-data
	 */
	public function testTheFlagIsNotAPropertyFilter(): void {
		$captured = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjects')->willReturnCallback(
			static function (array $query) use (&$captured): array {
				$captured = $query;
				return [];
			}
		);
		$service = new ExportService(
			new ExportServiceReaders(
				$this->createMock(RegisterMapper::class),
				$objectService,
				$this->createMock(CacheHandler::class)
			),
			new ExportServiceAccess(
				$this->createMock(IGroupManager::class),
				$this->createMock(PropertyRbacHandler::class),
				(new \ReflectionClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class))->newInstanceWithoutConstructor()
			)
		);

		$service->countExportRows(request: $this->request(['_excludePersonal' => 'true']));
		$this->assertArrayNotHasKey('_excludePersonal', $captured);
	}//end testTheFlagIsNotAPropertyFilter()
}//end class
