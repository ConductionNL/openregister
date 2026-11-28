<?php

/**
 * An app's register import hands its configuration to the processing catalogue seeder.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/processing-catalogue-seeded-on-import/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
 */

declare(strict_types=1);

namespace Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use OCA\OpenRegister\Kernel\Contracts\ProcessingCatalogueSeederInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The import calls the seeder once and reports its counts; a failing seeder never stops it.
 */
class ImportHandlerProcessingCatalogueTest extends TestCase {

	/**
	 * The seeder the handler is given.
	 *
	 * @var ProcessingCatalogueSeederInterface&MockObject
	 */
	private ProcessingCatalogueSeederInterface&MockObject $seeder;

	/**
	 * The handler under test.
	 *
	 * @var ImportHandler
	 */
	private ImportHandler $handler;

	/**
	 * A handler over empty registers and schemas, with the seeder set.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$schemaMapper = $this->createMock(originalClassName: SchemaMapper::class);
		$schemaMapper->method('getSlugToIdMap')->willReturn([]);
		$registerMapper = $this->createMock(originalClassName: RegisterMapper::class);
		$registerMapper->method('getSlugToIdMap')->willReturn([]);
		$mappingMapper = $this->createMock(originalClassName: MappingMapper::class);
		$mappingMapper->method('getSlugToIdMap')->willReturn([]);

		$this->seeder  = $this->createMock(originalClassName: ProcessingCatalogueSeederInterface::class);
		$this->handler = new ImportHandler(
			catalog: new SchemaCatalog(
				registers: $registerMapper,
				schemas: $schemaMapper,
				tables: $this->createMock(originalClassName: MagicMapper::class)
			),
			records: new ConfigurationImportRecords(
				configurations: $this->createMock(originalClassName: ConfigurationMapper::class),
				mappings: $mappingMapper,
				appConfig: $appConfig
			),
			schemaSteps: new SchemaImportSteps(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			appDataPath: '/tmp',
			objectService: $this->createMock(originalClassName: ObjectService::class)
		);
		$this->handler->setProcessingCatalogueSeeder(catalogueSeeder: $this->seeder);
	}//end setUp()

	/**
	 * The import hands the whole configuration to the seeder and reports what it wrote.
	 *
	 * @return void
	 */
	public function testTheDeclaredActivitiesReachTheSeederAndItsCountsTheResult(): void {
		$counts = ['created' => ['act-a'], 'kept' => [], 'failed' => []];
		$this->seeder->expects($this->once())
			->method('seed')
			->with($this->callback(callback: static fn (array $seen): bool => ($seen['x-test'] ?? null) === 'kept'))
			->willReturn($counts);

		$result = $this->handler->importFromJson(
			data: ['components' => ['schemas' => []], 'x-test' => 'kept'],
			configuration: new Configuration(),
			appId: 'learniq',
			version: '1.0.0'
		);

		self::assertSame(expected: $counts, actual: $result['processingActivities']);
	}//end testTheDeclaredActivitiesReachTheSeederAndItsCountsTheResult()

	/**
	 * A seeder that throws never stops the import.
	 *
	 * @return void
	 */
	public function testAFailingSeederNeverStopsTheImport(): void {
		$this->seeder->method('seed')->willThrowException(new RuntimeException(message: 'record unavailable'));

		$result = $this->handler->importFromJson(
			data: ['components' => ['schemas' => []]],
			configuration: new Configuration(),
			appId: 'learniq',
			version: '1.0.0'
		);

		self::assertArrayNotHasKey(key: 'processingActivities', array: $result);
	}//end testAFailingSeederNeverStopsTheImport()
}//end class
