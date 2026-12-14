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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * With a shape validator wired, a schema without a `properties` map is
 * refused before it is touched, and a well-shaped one passes on to the next
 * check.
 *
 * @covers \OCA\OpenRegister\Service\Configuration\ImportHandler
 * @uses   \OCA\OpenRegister\Service\Oas\OasRequestValidator
 * @uses \OCA\OpenRegister\Service\Configuration\SeedRelatedItems
 * @uses \OCA\OpenRegister\Service\Configuration\ImportDuplicates
 * @uses \OCA\OpenRegister\Service\Configuration\ShippedSchemaBaseline
 * @uses \OCA\OpenRegister\Service\Object\RefLoopGuard
 * @uses \OCA\OpenRegister\Service\Object\RefLoopGuardParser
 * @uses \OCA\OpenRegister\Service\Configuration\AppConfigurationRecord
 * @uses \OCA\OpenRegister\Service\Configuration\ImportedSchemaShape
 * @uses \OCA\OpenRegister\Service\Configuration\RejectedSchemaReport
 * @uses \OCA\OpenRegister\Service\Configuration\ForeignSeedSchema
 * @uses \OCA\OpenRegister\Service\Configuration\ArrayStructure
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords
 * @uses \OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup
 * @uses \OCA\OpenRegister\Service\Configuration\SchemaImportOptions
 * @uses \OCA\OpenRegister\Service\Configuration\SchemaImportSteps
 * @uses \OCA\OpenRegister\Service\Oas\DynamicAnchorScan
 * @uses \OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline
 * @uses \OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser
 * @uses \OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser
 * @uses \OCA\OpenRegister\Service\Object\ExactMultipleOfParsers
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\Configuration\ImportHandlerServices
 */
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
				appDataPath: '/tmp',
				logger: $this->createMock(LoggerInterface::class)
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
