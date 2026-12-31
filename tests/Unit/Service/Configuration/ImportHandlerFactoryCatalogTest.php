<?php

/**
 * The ImportHandler factory hands the handler the container's catalog port.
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

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceFactories;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandlerBuildRun;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The Configuration factory takes the register and schema catalog from the container,
 * through its Kernel port, instead of building the Core SchemaCatalog itself.
 */
class ImportHandlerFactoryCatalogTest extends TestCase {

	/**
	 * The handler the factory builds reads its mappers from the catalog the container returns.
	 *
	 * @return void
	 */
	public function testTheHandlerGetsTheContainersCatalog(): void {
		$schemas   = $this->createStub(SchemaMapperInterface::class);
		$registers = $this->createStub(RegisterMapperInterface::class);
		$tables    = $this->createStub(MagicMapperInterface::class);
		$catalog   = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('tables')->willReturn($tables);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($catalog): mixed {
				if ($id === RegisterSchemaCatalogInterface::class) {
					return $catalog;
				}

				if ($id === 'OCP\IConfig') {
					return $this->createStub(\OCP\IConfig::class);
				}

				return $this->createStub($id);
			}
		);
		$run = new ImportHandlerBuildRun(container: $container, logger: new NullLogger());

		$handler = (new ReflectionMethod(ConfigurationServiceFactories::class, 'newImportHandler'))->invoke(null, $run);

		$this->assertInstanceOf(expected: ImportHandler::class, actual: $handler);
		$this->assertSame(expected: $schemas, actual: (new ReflectionProperty(ImportHandler::class, 'schemaMapper'))->getValue($handler));
		$this->assertSame(expected: $registers, actual: (new ReflectionProperty(ImportHandler::class, 'registerMapper'))->getValue($handler));
		$this->assertSame(expected: $tables, actual: (new ReflectionProperty(ImportHandler::class, 'objectEntityMapper'))->getValue($handler));
	}//end testTheHandlerGetsTheContainersCatalog()
}//end class
