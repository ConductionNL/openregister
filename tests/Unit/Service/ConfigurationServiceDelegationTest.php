<?php

/**
 * ConfigurationService's thin delegations, the OpenConnector probe and the remote-version rethrow.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Service\Configuration\CacheHandler;
use OCA\OpenRegister\Service\Configuration\ConfigurationGitHosts;
use OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport;
use OCA\OpenRegister\Service\Configuration\ConfigurationServicePlatform;
use OCA\OpenRegister\Service\Configuration\ConfigurationTransferHandlers;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\PreviewHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each delegating method hands its arguments to the right handler and returns what it returns.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConfigurationService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationGitHosts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationServicePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationTransferHandlers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\FetchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetAppId::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationFileImport::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\AppImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport::class)]
class ConfigurationServiceDelegationTest extends TestCase {

	/** @var IAppManager&MockObject */
	private IAppManager $appManager;

	/** @var ContainerInterface&MockObject */
	private ContainerInterface $container;

	/** @var ImportHandler&MockObject */
	private ImportHandler $importHandler;

	/** @var ExportHandler&MockObject */
	private ExportHandler $exportHandler;

	/** @var UploadHandler&MockObject */
	private UploadHandler $uploadHandler;

	/** @var PreviewHandler&MockObject */
	private PreviewHandler $previewHandler;

	/** @var CacheHandler&MockObject */
	private CacheHandler $cacheHandler;

	/** @var ConfigurationMapper&MockObject */
	private ConfigurationMapper $mapper;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Services the container hands out, by id.
	 *
	 * @var array<string, object>
	 */
	private array $services = [];

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appManager     = $this->createMock(IAppManager::class);
		$this->container      = $this->createMock(ContainerInterface::class);
		$this->importHandler  = $this->createMock(ImportHandler::class);
		$this->exportHandler  = $this->createMock(ExportHandler::class);
		$this->uploadHandler  = $this->createMock(UploadHandler::class);
		$this->previewHandler = $this->createMock(PreviewHandler::class);
		$this->cacheHandler   = $this->createMock(CacheHandler::class);
		$this->mapper         = $this->createMock(ConfigurationMapper::class);
		$this->logger         = $this->createMock(LoggerInterface::class);

		$this->services = [ImportHandler::class => $this->importHandler, LoggerInterface::class => $this->logger];
		$this->container->method('get')->willReturnCallback(
			function (string $id): object {
				if (isset($this->services[$id]) === false) {
					throw new RuntimeException('no service ' . $id);
				}

				return $this->services[$id];
			}
		);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return ConfigurationService
	 */
	private function service(): ConfigurationService {
		return new ConfigurationService(
			configurationMapper: $this->mapper,
			platform: new ConfigurationServicePlatform(
				appManager: $this->appManager,
				container: $this->container,
				appConfig: $this->createMock(IAppConfig::class),
				logger: $this->logger
			),
			gitHosts: new ConfigurationGitHosts(
				githubHandler: $this->createMock(GitHubHandler::class),
				gitlabHandler: $this->createMock(GitLabHandler::class)
			),
			transfer: new ConfigurationTransferHandlers(
				cacheHandler: $this->cacheHandler,
				previewHandler: $this->previewHandler,
				exportHandler: $this->exportHandler,
				uploadHandler: $this->uploadHandler
			)
		);
	}//end service()

	/**
	 * Mark the connector app installed under its new id.
	 *
	 * @return void
	 */
	private function connectorInstalled(): void {
		$this->appManager->method('isInstalled')->willReturnCallback(static fn (string $id): bool => $id === 'integriq');
	}//end connectorInstalled()

	/**
	 * Without the connector app there is no connector, and export passes none.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-configuration-through-the-facade
	 *
	 * @return void
	 */
	public function testExportWithoutTheConnectorPassesNone(): void {
		$this->appManager->method('isInstalled')->willReturn(false);
		$input = ['title' => 'x'];
		$this->exportHandler->expects($this->once())->method('exportConfig')
			->with($input, true, null)->willReturn(['openapi' => '3.0.0']);

		self::assertSame(['openapi' => '3.0.0'], $this->service()->exportConfig($input, true));
	}//end testExportWithoutTheConnectorPassesNone()

	/**
	 * An installed connector app whose class does not load counts as absent.
	 *
	 * @return void
	 */
	public function testAnInstalledConnectorWithoutItsClassIsAbsent(): void {
		if (class_exists('OCA\\Integriq\\Service\\ConfigurationService') === true || class_exists('OCA\\OpenConnector\\Service\\ConfigurationService') === true) {
			self::markTestSkipped('The connector class loads in this process.');
		}

		$this->connectorInstalled();

		self::assertFalse($this->service()->hasOpenConnector());
	}//end testAnInstalledConnectorWithoutItsClassIsAbsent()

	/**
	 * A loadable connector the container resolves is handed to export and to an import with connector parts.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-export-configuration-through-the-facade
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAResolvedConnectorIsHandedToExportAndImport(): void {
		eval('namespace OCA\\Integriq\\Service; class ConfigurationService {}');
		$connector = new \OCA\Integriq\Service\ConfigurationService();
		$this->services['OCA\\Integriq\\Service\\ConfigurationService'] = $connector;
		$this->connectorInstalled();

		$this->exportHandler->expects($this->once())->method('exportConfig')
			->with([], false, $connector)->willReturn(['ok' => true]);
		$this->importHandler->expects($this->once())->method('setOpenConnectorConfigurationService')->with($connector);
		$data = ['components' => ['sources' => [['name' => 'src']]]];
		$this->importHandler->expects($this->once())->method('importConfiguration')
			->with($this->importOf(fields: [$data, null, 'me', 'app', '1.0.0', true]))->willReturn(['registers' => []]);

		$service = $this->service();
		self::assertSame(['ok' => true], $service->exportConfig());
		self::assertSame(['registers' => []], $service->importFromJson(data: $data, owner: 'me', appId: 'app', version: '1.0.0', force: true));
	}//end testAResolvedConnectorIsHandedToExportAndImport()

	/**
	 * A loadable connector the container cannot build counts as absent.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAConnectorTheContainerCannotBuildIsAbsent(): void {
		eval('namespace OCA\\Integriq\\Service; class ConfigurationService {}');
		$this->connectorInstalled();

		self::assertFalse($this->service()->hasOpenConnector());
	}//end testAConnectorTheContainerCannotBuildIsAbsent()

	/**
	 * An import without connector parts never asks for the connector.
	 *
	 * @return void
	 */
	public function testAnImportWithoutConnectorPartsSkipsTheConnector(): void {
		$this->appManager->expects($this->never())->method('isInstalled');
		$this->importHandler->expects($this->never())->method('setOpenConnectorConfigurationService');
		$this->importHandler->expects($this->once())->method('importConfiguration')->willReturn(['schemas' => []]);

		self::assertSame(['schemas' => []], $this->service()->importFromJson(data: ['components' => ['schemas' => []]]));
	}//end testAnImportWithoutConnectorPartsSkipsTheConnector()

	/**
	 * The typed import hands every field of the request to the import handler, the Configuration entity included.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @return void
	 */
	public function testTheTypedImportPassesEveryFieldToTheImportHandler(): void {
		$configuration = new Configuration();
		$data          = ['components' => ['schemas' => []]];
		$this->importHandler->expects($this->never())->method('setOpenConnectorConfigurationService');
		$this->importHandler->expects($this->once())->method('importConfiguration')
			->with($this->importOf(fields: [$data, $configuration, 'me', 'app', '1.0.0', true]))->willReturn(['schemas' => ['s']]);

		$import = (new ConfigurationJsonImport(data: $data, configuration: $configuration))
			->ownedBy(owner: 'me')->forApp(appId: 'app')->atVersion(version: '1.0.0')->forced(force: true);

		self::assertSame(['schemas' => ['s']], $this->service()->importConfiguration(import: $import));
	}//end testTheTypedImportPassesEveryFieldToTheImportHandler()

	/**
	 * A constraint on the import the handler receives: its data, configuration, owner, app ID, version and force flag.
	 *
	 * @param array<int, mixed> $fields The expected fields, in that order.
	 *
	 * @return \PHPUnit\Framework\Constraint\Callback<ConfigurationJsonImport>
	 */
	private function importOf(array $fields): \PHPUnit\Framework\Constraint\Callback {
		return $this->callback(callback: static fn (ConfigurationJsonImport $import): bool => self::fieldsOf(import: $import) === $fields);
	}//end importOf()

	/**
	 * The fields of an import, in the order of importFromJson()'s parameters.
	 *
	 * @param ConfigurationJsonImport $import The import.
	 *
	 * @return array<int, mixed>
	 */
	private static function fieldsOf(ConfigurationJsonImport $import): array {
		return [$import->data, $import->configuration, $import->owner(), $import->appId(), $import->version(), $import->force()];
	}//end fieldsOf()

	/**
	 * The deprecated six-parameter wrapper makes the same handler call and gives the same result as the typed form.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @return void
	 */
	public function testTheDeprecatedWrapperMatchesTheTypedForm(): void {
		$configuration = new Configuration();
		$data          = ['components' => ['registers' => []]];
		$calls         = [];
		$this->importHandler->expects($this->exactly(count: 2))->method('importConfiguration')->willReturnCallback(
			function (ConfigurationJsonImport $import) use (&$calls): array {
				$calls[] = self::fieldsOf(import: $import);
				return ['registers' => ['r']];
			}
		);

		$service = $this->service();
		$wrapped = $service->importFromJson(data: $data, configuration: $configuration, owner: 'o', appId: 'a', version: '2.0.0');
		$typed   = $service->importConfiguration(
			import: (new ConfigurationJsonImport(data: $data, configuration: $configuration))->ownedBy(owner: 'o')->forApp(appId: 'a')->atVersion(version: '2.0.0')
		);

		self::assertSame($typed, $wrapped);
		self::assertSame($calls[0], $calls[1]);
		self::assertSame([$data, $configuration, 'o', 'a', '2.0.0', false], $calls[0]);
	}//end testTheDeprecatedWrapperMatchesTheTypedForm()

	/**
	 * Upload, file-path import, preview and the cache handler are straight delegations.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-upload-resolution-accepts-file-url-or-inline-json
	 *
	 * @return void
	 */
	public function testStraightDelegations(): void {
		$this->uploadHandler->expects($this->once())->method('getUploadedJson')
			->with(['url' => 'u'], null)->willReturn(['a' => 1]);
		$this->importHandler->expects($this->once())->method('importFile')
			->with(new \OCA\OpenRegister\Service\Configuration\ConfigurationFileImport('app', 'lib/Settings/x.json', '2.0', true))->willReturn(['b' => 2]);
		$configuration = new Configuration();
		$preview       = new JSONResponse(['error' => 'x'], 400);
		$this->previewHandler->expects($this->once())->method('previewConfigurationChanges')
			->with($configuration)->willReturn($preview);

		$service = $this->service();
		self::assertSame(['a' => 1], $service->getUploadedJson(['url' => 'u'], null));
		self::assertSame(['b' => 2], $service->importFromFilePath('app', 'lib/Settings/x.json', '2.0', true));
		self::assertSame($preview, $service->previewConfigurationChanges($configuration));
		self::assertSame($this->cacheHandler, $service->getCacheHandler());
	}//end testStraightDelegations()

	/**
	 * An app import runs inside a system-operation scope.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-app-imports-its-bundled-configuration-through-the-facade
	 *
	 * @return void
	 */
	public function testAnAppImportRunsAsASystemOperation(): void {
		$scoped = null;
		$this->importHandler->expects($this->once())->method('importApp')
			->with(new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport('app', ['x' => 1], '3.0', false))
			->willReturnCallback(
				static function () use (&$scoped): array {
					$scoped = (new SystemOperationContext())->isActive();
					return ['c' => 3];
				}
			);

		self::assertSame(['c' => 3], $this->service()->importFromApp('app', ['x' => 1], '3.0'));
		self::assertTrue($scoped);
		self::assertFalse((new SystemOperationContext())->isActive());
	}//end testAnAppImportRunsAsASystemOperation()

	/**
	 * The contract's importApp hands the caller's AppImport on unchanged, forced flag included, as a system operation.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-app-imports-its-bundled-configuration-through-the-facade
	 *
	 * @return void
	 */
	public function testImportAppPassesTheForcedImportOnAsASystemOperation(): void {
		$import = new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport(appId: 'app', data: ['x' => 1], version: '3.0', force: true);
		$scoped = null;
		$this->importHandler->expects($this->once())->method('importApp')
			->with($this->identicalTo($import))
			->willReturnCallback(
				static function () use (&$scoped): array {
					$scoped = (new SystemOperationContext())->isActive();
					return ['d' => 4];
				}
			);

		self::assertSame(['d' => 4], $this->service()->importApp($import));
		self::assertTrue($scoped);
	}//end testImportAppPassesTheForcedImportOnAsASystemOperation()

	/**
	 * A Guzzle failure while recording the remote version is logged and rethrown.
	 *
	 * @return void
	 */
	public function testAGuzzleFailureWhileCheckingIsLoggedAndRethrown(): void {
		$client = $this->createMock(Client::class);
		$client->method('request')->willReturn(new Response(200, ['Content-Type' => 'application/json'], '{"version":"1.2.0"}'));
		$this->services[Client::class] = $client;

		$failure = new ConnectException('refused', new Request('GET', 'https://example.org/c.json'));
		$this->mapper->method('update')->willThrowException($failure);
		$this->logger->expects($this->once())->method('error')->with(
			'[ConfigurationService] Failed to check remote version for configuration 42: refused',
			$this->anything()
		);

		$configuration = new Configuration();
		$configuration->setId(42);
		$configuration->setSourceType('url');
		$configuration->setSourceUrl('https://example.org/c.json');

		$this->expectExceptionObject($failure);
		$this->service()->checkRemoteVersion($configuration);
	}//end testAGuzzleFailureWhileCheckingIsLoggedAndRethrown()
}//end class
