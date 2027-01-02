<?php

/**
 * Tests that importFromApp() gives the registers it imports their Files folder.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-an-app-imported-register-has-its-files-folder-when-the-import-returns-req-rfai-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use GuzzleHttp\Client;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Files\Service\File\RegisterFolderProvisioner;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportComponent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ListedSeed::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReferenceIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\RegisterSchemaLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\RegisterScopedSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReferenceTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\StoredAppConfiguration::class)]
class ImportHandlerRegisterFolderTest extends TestCase {

	/**
	 * Register mapper double.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registerMapper;

	/**
	 * The register the import creates.
	 *
	 * @var Register
	 */
	private Register $created;

	/**
	 * The handler under test.
	 *
	 * @var ImportHandler
	 */
	private ImportHandler $handler;

	/**
	 * Wire an import that creates one register.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$config = new Configuration();
		$config->setApp('portaliq');
		$config->setVersion('0.1.0');
		$config->setRegisters([]);
		$config->setSchemas([]);
		$config->setObjects([]);
		$ref = new ReflectionClass($config);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($config, 7);

		$configurationMapper = $this->createMock(ConfigurationMapper::class);
		$configurationMapper->method('findBySourceUrl')->willReturn(null);
		$configurationMapper->method('findByApp')->willReturn([$config]);
		$configurationMapper->method('update')->willReturnArgument(0);

		$this->created = new Register();
		$this->created->setId(5);
		$this->created->setSlug('portal');

		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->registerMapper->method('createFromArray')->willReturn($this->created);
		$this->registerMapper->method('update')->willReturnArgument(0);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$this->handler = new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->registerMapper,
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $configurationMapper,
					mappings: $this->createMock(MappingMapper::class),
					appConfig: $appConfig
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);
	}

	/**
	 * App configuration data that ships one register.
	 *
	 * @return array<string, mixed>
	 */
	private function data(): array {
		return [
			'components' => [
				'registers' => [
					'portal' => ['slug' => 'portal', 'title' => 'Portal', 'version' => '1.0.0'],
				],
			],
		];
	}

	/**
	 * The provisioner receives exactly the registers the import returned.
	 *
	 * @return void
	 */
	public function testImportedRegistersAreProvisioned(): void {
		$provisioner = $this->createMock(RegisterFolderProvisioner::class);
		$provisioner->expects($this->once())
			->method('ensureFolders')
			->with(
				$this->callback(
					fn (array $registers): bool => count($registers) === 1 && $registers[0] === $this->created
				)
			)
			->willReturn(['provisioned' => 1, 'present' => 0, 'failed' => 0]);
		$this->handler->setRegisterFolderProvisioner($provisioner);

		$result = $this->handler->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('portaliq', $this->data(), '0.2.0', force: false));

		$this->assertSame([$this->created], array_values($result['registers']));
	}

	/**
	 * A provisioner that throws does not fail the import.
	 *
	 * @return void
	 */
	public function testAThrowingProvisionerDoesNotFailTheImport(): void {
		$provisioner = $this->createMock(RegisterFolderProvisioner::class);
		$provisioner->method('ensureFolders')->willThrowException(new RuntimeException('storage gone'));
		$this->handler->setRegisterFolderProvisioner($provisioner);

		$result = $this->handler->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('portaliq', $this->data(), '0.2.0', force: false));

		$this->assertCount(1, $result['registers']);
	}

	/**
	 * Without a provisioner the import runs as before and the register has no folder.
	 *
	 * @return void
	 */
	public function testWithoutAProvisionerTheImportRunsAsBefore(): void {
		$result = $this->handler->importApp(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('portaliq', $this->data(), '0.2.0', force: false));

		$this->assertCount(1, $result['registers']);
		$this->assertNull($this->created->getFolder());
	}
}
