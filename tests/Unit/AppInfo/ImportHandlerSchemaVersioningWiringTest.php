<?php

declare(strict_types=1);

/**
 * The container hands the import handler its schema versioning service (#4102).
 *
 * A setter with a green test suite and no caller is a guard that never runs,
 * so this asserts the wiring from the caller: the configuration registrar's optional
 * import services.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppInfo
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use GuzzleHttp\Client;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceFactories;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandlerBuildRun;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Configuration registrar wiring of the import handler's schema versioning.
 */
class ImportHandlerSchemaVersioningWiringTest extends TestCase {

	/**
	 * The optional import services include the schema versioning, through its Kernel contract.
	 *
	 * @return void
	 */
	public function testTheImportHandlerIsGivenTheSchemaVersioningService(): void {
		$handler = new ImportHandler(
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
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);

		$versioning = $this->createMock(SchemaEvolutionInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($versioning): object {
				if ($id === SchemaEvolutionInterface::class) {
					return $versioning;
				}

				throw new RuntimeException('not in this test: ' . $id);
			}
		);

		(new ReflectionMethod(ConfigurationServiceFactories::class, 'attachOptionalImportServices'))->invoke(
			null,
			$handler,
			new ImportHandlerBuildRun(container: $container, logger: $this->createMock(LoggerInterface::class))
		);

		$this->assertSame($versioning, (new ReflectionProperty(ImportHandler::class, 'schemaVersioning'))->getValue($handler));
	}//end testTheImportHandlerIsGivenTheSchemaVersioningService()

	/**
	 * The factory hands the import its selectielijst seeder, or `components.selectionLists` is dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function testTheImportHandlerIsGivenTheSelectionListSeeder(): void {
		$handler = new ImportHandler(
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
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);

		$seeder = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Compliance\SelectionListSeedingInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($seeder): object {
				if ($id === \OCA\OpenRegister\Kernel\Contracts\Compliance\SelectionListSeedingInterface::class) {
					return $seeder;
				}

				throw new RuntimeException('not in this test: ' . $id);
			}
		);

		(new ReflectionMethod(ConfigurationServiceFactories::class, 'attachOptionalImportServices'))->invoke(
			null,
			$handler,
			new ImportHandlerBuildRun(container: $container, logger: $this->createMock(LoggerInterface::class))
		);

		$this->assertSame($seeder, (new ReflectionProperty(ImportHandler::class, 'selectionListSeeder'))->getValue($handler));
	}//end testTheImportHandlerIsGivenTheSelectionListSeeder()
}//end class
