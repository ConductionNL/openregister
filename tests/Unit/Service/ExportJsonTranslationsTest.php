<?php

/**
 * A JSON export keeps a translatable property's language-keyed value whole.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @spec openspec/specs/register-i18n/spec.md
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
class ExportJsonTranslationsTest extends TestCase {

	/**
	 * An export service over one object whose translatable `omschrijving` holds two languages.
	 *
	 * The search answers the stored entity, as ObjectService::searchObjects does for a plain
	 * export query (no _extend, _fields, _filter or _unset, and no property authorization).
	 *
	 * @return ExportService The service.
	 */
	private function service(): ExportService {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setObject(['naam' => 'Paspoort', 'omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application']]);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjects')->willReturnOnConsecutiveCalls([$object], []);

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
	}//end service()

	/**
	 * The JSON export keeps `{"nl": ..., "en": ...}` for a translatable property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-json-export-includes-all-translations
	 *
	 * @return void
	 */
	public function testTheJsonExportKeepsEveryLanguageOfATranslatableProperty(): void {
		$schema = new Schema();
		$schema->setSlug('producten');
		$schema->setProperties(['naam' => ['type' => 'string'], 'omschrijving' => ['type' => 'string', 'translatable' => true]]);

		$json = $this->service()->exportToJson(request: new ObjectExportRequest(schema: $schema, filters: []));
		$rows = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		$this->assertCount(1, $rows);
		$this->assertSame(['nl' => 'Paspoort aanvragen', 'en' => 'Passport application'], $rows[0]['omschrijving']);
		$this->assertSame('Paspoort', $rows[0]['naam']);
	}//end testTheJsonExportKeepsEveryLanguageOfATranslatableProperty()
}//end class
