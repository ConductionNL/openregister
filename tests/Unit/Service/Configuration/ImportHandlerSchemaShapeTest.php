<?php

/**
 * ImportHandler::importSchema() refuses a malformed schema shape.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use GuzzleHttp\Client;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * With a shape validator wired, a schema without a `properties` map is
 * refused before it is touched, and a well-shaped one passes on to the next
 * check.
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasRequestValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportDuplicates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedSchemaBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RefLoopGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RefLoopGuardParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\AppConfigurationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\RejectedSchemaReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ForeignSeedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ArrayStructure::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\DynamicAnchorScan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfParsers::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\AppImportJobRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft06::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft07::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft201909::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft202012::class)]
class ImportHandlerSchemaShapeTest extends TestCase {

	/**
	 * Build the handler with a real shape validator.
	 *
	 * @return ImportHandler
	 */
	private function handler(): ImportHandler {
		return new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->createMock(RegisterMapper::class),
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $this->createMock(ConfigurationMapper::class),
					mappings: $this->createMock(MappingMapper::class),
					appConfig: $this->createMock(IAppConfig::class)
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(
					shapeValidator: new OasRequestValidator()
				),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);
	}//end handler()

	/**
	 * A `properties` value that is not a map is refused with the failing path.
	 *
	 * @return void
	 */
	public function testAPropertiesListIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('imported schema fails OAS-shape validation: ');

		$this->handler()->importSchema(
			definition: new ImportedSchemaLookup(data: ['slug' => 'demo', 'title' => 'Demo', 'properties' => 'not a map']),
			slugsAndIdsMap: []
		);
	}//end testAPropertiesListIsRefused()

	/**
	 * A schema without `properties` is refused.
	 *
	 * @return void
	 */
	public function testAMissingPropertiesMapIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('imported schema fails OAS-shape validation');

		$this->handler()->importSchema(
			definition: new ImportedSchemaLookup(data: ['slug' => 'demo', 'title' => 'Demo']),
			slugsAndIdsMap: []
		);
	}//end testAMissingPropertiesMapIsRefused()

	/**
	 * A well-shaped schema passes the shape check and meets the slug check next.
	 *
	 * @return void
	 */
	public function testAWellShapedSchemaReachesTheSlugCheck(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("missing a 'slug'");

		$this->handler()->importSchema(
			definition: new ImportedSchemaLookup(data: ['title' => 'Demo', 'properties' => ['name' => ['type' => 'string']]]),
			slugsAndIdsMap: []
		);
	}//end testAWellShapedSchemaReachesTheSlugCheck()

	/**
	 * A schema as OpenRegister's own export writes it, with a null description
	 * and no properties (an empty map decodes as `[]`), passes the shape check.
	 *
	 * @return void
	 */
	public function testAnExportedSchemaWithoutPropertiesOrDescriptionPasses(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("missing a 'slug'");

		$this->handler()->importSchema(
			definition: new ImportedSchemaLookup(data: ['title' => 'Demo', 'description' => null, 'properties' => []]),
			slugsAndIdsMap: []
		);
	}//end testAnExportedSchemaWithoutPropertiesOrDescriptionPasses()

	/**
	 * A non-empty list of properties is still refused: it is not a map.
	 *
	 * @return void
	 */
	public function testANonEmptyPropertiesListIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('imported schema fails OAS-shape validation');

		$this->handler()->importSchema(
			definition: new ImportedSchemaLookup(data: ['slug' => 'demo', 'title' => 'Demo', 'properties' => [['type' => 'string']]]),
			slugsAndIdsMap: []
		);
	}//end testANonEmptyPropertiesListIsRefused()
}//end class
