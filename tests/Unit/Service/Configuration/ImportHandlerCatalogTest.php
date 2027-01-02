<?php

/**
 * ImportHandler hands its own catalog to the helpers that look up registers and schemas.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec exclude Component wiring only (#16986): no behaviour change.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingImportStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandlerServices;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The seed helpers read registers and schemas through the catalog ImportHandler was given,
 * so the Configuration import never builds the Core SchemaCatalog itself.
 */
class ImportHandlerCatalogTest extends TestCase {

	/**
	 * The catalog the handler is built with.
	 *
	 * @var RegisterSchemaCatalogInterface
	 */
	private RegisterSchemaCatalogInterface $catalog;

	/**
	 * The handler under test.
	 *
	 * @var ImportHandler
	 */
	private ImportHandler $handler;

	/**
	 * Build the handler over a catalog stub.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$this->handler = new ImportHandler(
			catalog: $this->catalog,
			services: new ImportHandlerServices(
				records: new ConfigurationImportRecords(
					configurations: $this->createStub(ConfigurationMapperInterface::class),
					mappings: $this->createStub(MappingImportStoreInterface::class),
					appConfig: $this->createStub(IAppConfig::class)
				),
				schemaSteps: new SchemaImportSteps(),
				objectService: $this->createStub(ObjectOperationsInterface::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: new NullLogger())
			)
		);
	}//end setUp()

	/**
	 * The unlinked-schema lookup gets the handler's own catalog.
	 *
	 * @return void
	 */
	public function testOwnUnlinkedSchemasUsesTheGivenCatalog(): void {
		$helper = (new ReflectionMethod(ImportHandler::class, 'ownUnlinkedSchemas'))->invoke($this->handler);

		$this->assertSame(expected: $this->catalog, actual: (new ReflectionProperty($helper, 'catalog'))->getValue($helper));
	}//end testOwnUnlinkedSchemasUsesTheGivenCatalog()

	/**
	 * The external seed target gets the handler's own catalog.
	 *
	 * @return void
	 */
	public function testExternalSeedTargetUsesTheGivenCatalog(): void {
		$helper = (new ReflectionMethod(ImportHandler::class, 'externalSeedTarget'))->invoke($this->handler);

		$this->assertSame(expected: $this->catalog, actual: (new ReflectionProperty($helper, 'catalog'))->getValue($helper));
	}//end testExternalSeedTargetUsesTheGivenCatalog()
}//end class
