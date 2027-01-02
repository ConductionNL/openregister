<?php

declare(strict_types=1);

/**
 * ImportHandler External Seed Catalog Tests
 *
 * Unit tests for the catalog ImportHandler hands to ExternalSeedTarget: the one it was
 * given, not a Db catalog it builds itself.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use OCA\OpenRegister\Service\Configuration\ExternalSeedTarget;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandlerServices;
use OCA\OpenRegister\Service\Configuration\OwnUnlinkedSchemas;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * The external seed target works on the catalog the handler was given.
 */
class ImportHandlerExternalSeedCatalogTest extends TestCase {

	/**
	 * The external seed target and the unlinked-schema check hold the very catalog the
	 * handler was constructed with, and the handler builds each once.
	 *
	 * @return void
	 */
	public function testTheExternalSeedTargetUsesTheGivenCatalog(): void {
		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$handler = new ImportHandler(
			catalog: $catalog,
			services: new ImportHandlerServices(
				records: new ConfigurationImportRecords(
					configurations: $this->createMock(ConfigurationMapper::class),
					mappings: $this->createMock(MappingMapper::class),
					appConfig: $this->createMock(IAppConfig::class)
				),
				schemaSteps: new SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);

		$method = (new ReflectionClass(ImportHandler::class))->getMethod('externalSeedTarget');
		$target = $method->invoke($handler);

		$this->assertInstanceOf(ExternalSeedTarget::class, $target);
		$this->assertSame($catalog, (new ReflectionClass(ExternalSeedTarget::class))->getProperty('catalog')->getValue($target));
		$this->assertSame($target, $method->invoke($handler));

		$own = (new ReflectionClass(ImportHandler::class))->getMethod('ownUnlinkedSchemas');
		$unlinked = $own->invoke($handler);
		$this->assertInstanceOf(OwnUnlinkedSchemas::class, $unlinked);
		$this->assertSame($catalog, (new ReflectionClass(OwnUnlinkedSchemas::class))->getProperty('catalog')->getValue($unlinked));
		$this->assertSame($unlinked, $own->invoke($handler));
	}//end testTheExternalSeedTargetUsesTheGivenCatalog()
}//end class
