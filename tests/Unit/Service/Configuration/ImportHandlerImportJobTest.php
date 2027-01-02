<?php

/**
 * Tests that importFromApp() runs under its own import job id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-configuration-import-must-run-under-its-own-import-job-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use GuzzleHttp\Client;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\AppImportJobRecorder;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use OCA\OpenRegister\Service\Configuration\FinishedImportJob;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportComponent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ListedSeed::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReferenceIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedVersionLedger::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\AppImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedConfigurationUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportDuplicates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedSchemaBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\AppConfigurationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\RejectedSchemaReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ForeignSeedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ArrayStructure::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\FinishedImportJob::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\MockImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\TraceArguments::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\AppImportJobRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ImportActingUser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ListedObjectsPass::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\RegisterScopedSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReferenceTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\StoredAppConfiguration::class)]
class ImportHandlerImportJobTest extends TestCase {
	/**
	 * Configuration mapper double.
	 *
	 * @var ConfigurationMapper&MockObject
	 */
	private ConfigurationMapper&MockObject $configurationMapper;

	/**
	 * App config double.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Recorder double.
	 *
	 * @var AppImportJobRecorder&MockObject
	 */
	private AppImportJobRecorder&MockObject $recorder;

	/**
	 * Wire the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->configurationMapper = $this->createMock(ConfigurationMapper::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->recorder = $this->createMock(AppImportJobRecorder::class);

		$config = new Configuration();
		$config->setApp('learniq.demo');
		$config->setVersion('0.1.0');
		$config->setRegisters([]);
		$config->setSchemas([]);
		$config->setObjects([]);
		$ref = new ReflectionClass($config);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($config, 7);

		$this->configurationMapper->method('findBySourceUrl')->willReturn(null);
		$this->configurationMapper->method('findByApp')->willReturn([$config]);
		$this->configurationMapper->method('update')->willReturnArgument(0);
	}

	/**
	 * The handler under test.
	 *
	 * @param AppImportJobRecorder|null $recorder The recorder, or null for an untagged import.
	 *
	 * @return ImportHandler
	 */
	private function handler(?AppImportJobRecorder $recorder): ImportHandler {
		return new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->createMock(RegisterMapper::class),
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $this->configurationMapper,
					mappings: $this->createMock(MappingMapper::class),
					appConfig: $this->appConfig,
					importJobs: $recorder
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);
	}

	/**
	 * The import runs between begin() and end(), then is recorded and returns its id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-first-demo-import-is-recorded
	 *
	 * @return void
	 */
	public function testImportFromAppStampsTheImportAndClearsTheStamp(): void {
		$calls = [];
		$this->appConfig->method('getValueString')->willReturnCallback(
			function () use (&$calls): string {
				$calls[] = 'import';
				return '';
			}
		);
		$this->recorder->expects($this->once())->method('begin')->willReturnCallback(
			function () use (&$calls): string {
				$calls[] = 'begin';
				return 'job-1';
			}
		);
		$this->recorder->expects($this->once())->method('end')->willReturnCallback(
			function () use (&$calls): void {
				$calls[] = 'end';
			}
		);
		$this->recorder->expects($this->once())
			->method('recordFinished')
			->with(new FinishedImportJob(appId: 'learniq.demo', importJobId: 'job-1', version: '0.2.0', objectsWritten: 0))
			->willReturn(true);

		$result = $this->handler($this->recorder)->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('learniq.demo', ['components' => []], '0.2.0', force: false));

		$this->assertSame('job-1', $result['importJobId']);
		$this->assertSame('begin', $calls[0]);
		$this->assertSame('end', $calls[count($calls) - 1]);
		$this->assertContains('import', $calls, 'The import itself ran between begin() and end().');
	}

	/**
	 * A job that recorded nothing returns a null importJobId.
	 *
	 * @return void
	 */
	public function testAnUnrecordedJobReturnsANullImportJobId(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->recorder->method('begin')->willReturn('job-2');
		$this->recorder->method('recordFinished')->willReturn(false);

		$result = $this->handler($this->recorder)->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('learniq.demo', ['components' => []], '0.2.0', force: false));

		$this->assertNull($result['importJobId']);
	}

	/**
	 * A throwing import still ends the stamp, and is not recorded.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-failing-import-does-not-leak-its-stamp
	 *
	 * @return void
	 */
	public function testTheStampIsClearedWhenTheImportThrows(): void {
		$this->appConfig->method('getValueString')->willThrowException(new RuntimeException('database gone'));
		$this->recorder->method('begin')->willReturn('job-3');
		$this->recorder->expects($this->once())->method('end');
		$this->recorder->expects($this->never())->method('recordFinished');

		$this->expectException(Exception::class);

		$this->handler($this->recorder)->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('learniq.demo', ['components' => []], '0.2.0', force: false));
	}

	/**
	 * Without a recorder the import runs untagged, as before this change.
	 *
	 * @return void
	 */
	public function testWithoutARecorderTheImportRunsUntagged(): void {
		$this->appConfig->method('getValueString')->willReturn('');

		$result = $this->handler(null)->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('learniq.demo', ['components' => []], '0.2.0', force: false));

		$this->assertArrayHasKey('importJobId', $result);
		$this->assertNull($result['importJobId']);
	}
}
