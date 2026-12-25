<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;
use OCA\OpenRegister\Service\Configuration\CacheHandler;
use OCA\OpenRegister\Service\Configuration\ConfigurationGitHosts;
use OCA\OpenRegister\Service\Configuration\ConfigurationServicePlatform;
use OCA\OpenRegister\Service\Configuration\ConfigurationTransferHandlers;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use OCA\OpenRegister\Service\Configuration\PreviewHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Service\ConfigurationService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * ConfigurationService's public methods no test called by name: the configured app version
 * (read and write), the git host accessors and searches, and the connector presence probe.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class ConfigurationServiceVersionAndHostsDirectTest extends TestCase {

	private ConfigurationMapper&MockObject $mapper;

	private IAppConfig&MockObject $appConfig;

	private IAppManager&MockObject $appManager;

	private LoggerInterface&MockObject $logger;

	private GitHubHandler&MockObject $github;

	private GitLabHandler&MockObject $gitlab;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper     = $this->createMock(ConfigurationMapper::class);
		$this->appConfig  = $this->createMock(IAppConfig::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->github     = $this->createMock(GitHubHandler::class);
		$this->gitlab     = $this->createMock(GitLabHandler::class);
	}//end setUp()

	private function service(): ConfigurationService {
		return new ConfigurationService(
			configurationMapper: $this->mapper,
			platform: new ConfigurationServicePlatform(
				appManager: $this->appManager,
				container: $this->createMock(ContainerInterface::class),
				appConfig: $this->appConfig,
				logger: $this->logger
			),
			gitHosts: new ConfigurationGitHosts(githubHandler: $this->github, gitlabHandler: $this->gitlab),
			transfer: new ConfigurationTransferHandlers(
				cacheHandler: $this->createMock(CacheHandler::class),
				previewHandler: $this->createMock(PreviewHandler::class),
				exportHandler: $this->createMock(ExportHandler::class),
				uploadHandler: $this->createMock(UploadHandler::class)
			)
		);
	}//end service()

	private function configuration(?string $version): Configuration {
		$configuration = new Configuration();
		$configuration->setVersion($version);
		return $configuration;
	}//end configuration()

	public function testTheVersionComesFromTheAppsFirstConfiguration(): void {
		$this->mapper->expects($this->once())->method('findByApp')->with('pipelinq')
			->willReturn([$this->configuration('2.4.0'), $this->configuration('1.0.0')]);
		$this->appConfig->expects($this->never())->method('getValueString');

		$this->assertSame('2.4.0', $this->service()->getConfiguredAppVersion('pipelinq'));
	}//end testTheVersionComesFromTheAppsFirstConfiguration()

	public function testAnEmptyConfigurationVersionFallsBackToTheLegacyKey(): void {
		$this->mapper->method('findByApp')->willReturn([$this->configuration('')]);
		$this->appConfig->expects($this->once())->method('getValueString')
			->with('openregister', 'pipelinq_config_version', '')->willReturn('1.3.0');

		$this->assertSame('1.3.0', $this->service()->getConfiguredAppVersion('pipelinq'));
	}//end testAnEmptyConfigurationVersionFallsBackToTheLegacyKey()

	public function testNoConfigurationAndNoLegacyKeyIsNull(): void {
		$this->mapper->method('findByApp')->willReturn([]);
		$this->appConfig->method('getValueString')->willReturn('');

		$this->assertNull($this->service()->getConfiguredAppVersion('pipelinq'));
	}//end testNoConfigurationAndNoLegacyKeyIsNull()

	public function testAFailingLookupIsLoggedAndNull(): void {
		$this->mapper->method('findByApp')->willThrowException(new Exception('db down'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Failed to get configured app version'), $this->callback(
				static fn (array $context): bool => $context['appId'] === 'pipelinq' && $context['error'] === 'db down'
			));

		$this->assertNull($this->service()->getConfiguredAppVersion('pipelinq'));
	}//end testAFailingLookupIsLoggedAndNull()

	public function testSettingTheVersionWritesTheLegacyKey(): void {
		$this->appConfig->expects($this->once())->method('setValueString')
			->with('openregister', 'dossiq_config_version', '3.1.0');
		$this->logger->expects($this->once())->method('info');
		$this->logger->expects($this->never())->method('error');

		$this->service()->setConfiguredAppVersion('dossiq', '3.1.0');
	}//end testSettingTheVersionWritesTheLegacyKey()

	public function testAFailingWriteIsLoggedNotThrown(): void {
		$this->appConfig->method('setValueString')->willThrowException(new Exception('read-only'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Failed to set configured app version'), $this->callback(
				static fn (array $context): bool => $context['version'] === '3.1.0' && $context['error'] === 'read-only'
			));

		$this->service()->setConfiguredAppVersion('dossiq', '3.1.0');
	}//end testAFailingWriteIsLoggedNotThrown()

	public function testTheGitHostAccessorsReturnTheWiredHandlers(): void {
		$service = $this->service();

		$this->assertSame($this->github, $service->getGitHubHandler());
		$this->assertSame($this->gitlab, $service->getGitLabHandler());
	}//end testTheGitHostAccessorsReturnTheWiredHandlers()

	public function testSearchGitHubPassesThePageAsAValue(): void {
		$this->github->expects($this->once())->method('searchConfigurations')
			->with('woo', $this->callback(static fn (RepositorySearchPage $page): bool => $page->page === 3 && $page->perPage === 10))
			->willReturn(['total_count' => 1]);

		$this->assertSame(['total_count' => 1], $this->service()->searchGitHub('woo', 3, 10));
	}//end testSearchGitHubPassesThePageAsAValue()

	public function testSearchGitLabPassesTheTermsAndPage(): void {
		$this->gitlab->expects($this->once())->method('searchConfigurations')->with('zaak', 2, 5)->willReturn(['items' => []]);

		$this->assertSame(['items' => []], $this->service()->searchGitLab('zaak', 2, 5));
	}//end testSearchGitLabPassesTheTermsAndPage()

	public function testNoConnectorWhenNoConnectorAppIsInstalled(): void {
		$this->appManager->method('isInstalled')->willReturn(false);

		$this->assertFalse($this->service()->hasOpenConnector());
	}//end testNoConnectorWhenNoConnectorAppIsInstalled()

	public function testNoConnectorWhenTheInstalledAppsServiceClassIsAbsent(): void {
		$this->appManager->method('isInstalled')->willReturn(true);
		if (class_exists('OCA\\Integriq\\Service\\ConfigurationService') || class_exists('OCA\\OpenConnector\\Service\\ConfigurationService')) {
			$this->markTestSkipped('A connector app is on the autoload path.');
		}

		$this->assertFalse($this->service()->hasOpenConnector());
	}//end testNoConnectorWhenTheInstalledAppsServiceClassIsAbsent()
	private function versions(?string $local, ?string $remote, ?\DateTime $checked = null): Configuration {
		$configuration = new Configuration();
		$configuration->setLocalVersion($local);
		$configuration->setRemoteVersion($remote);
		$configuration->setLastChecked($checked);
		return $configuration;
	}//end versions()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#version-comparison-reports-an-available-update
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-check-a-configuration-against-its-remote-version
	 *
	 * @return void
	 */
	public function testANewerRemoteIsAnUpdate(): void {
		$result = $this->service()->compareVersions($this->versions('1.2.0', '1.10.0', new \DateTime('2026-12-06T10:00:00+00:00')));

		$this->assertSame(
			['hasUpdate' => true, 'localVersion' => '1.2.0', 'remoteVersion' => '1.10.0', 'lastChecked' => '2026-12-06T10:00:00+00:00', 'message' => 'Update available: 1.2.0 → 1.10.0'],
			$result
		);
	}//end testANewerRemoteIsAnUpdate()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-check-a-configuration-against-its-remote-version
	 */
	public function testEqualVersionsAreUpToDate(): void {
		$result = $this->service()->compareVersions($this->versions('2.0.0', '2.0.0'));

		$this->assertFalse($result['hasUpdate']);
		$this->assertNull($result['lastChecked']);
		$this->assertSame('Local version is up to date', $result['message']);
	}//end testEqualVersionsAreUpToDate()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-check-a-configuration-against-its-remote-version
	 */
	public function testANewerLocalIsNoUpdate(): void {
		$result = $this->service()->compareVersions($this->versions('3.0.0', '2.9.9'));

		$this->assertFalse($result['hasUpdate']);
		$this->assertSame('Local version is newer than remote version', $result['message']);
	}//end testANewerLocalIsNoUpdate()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#missing-version-information-is-reported-not-assumed
	 *
	 * @return void
	 */
	public function testAMissingVersionSaysWhichOne(): void {
		$noLocal  = $this->service()->compareVersions($this->versions(null, '1.0.0'));
		$noRemote = $this->service()->compareVersions($this->versions('1.0.0', null));

		$this->assertFalse($noLocal['hasUpdate']);
		$this->assertSame('No local version information available', $noLocal['message']);
		$this->assertFalse($noRemote['hasUpdate']);
		$this->assertSame('No remote version information available. Check remote version first.', $noRemote['message']);
	}//end testAMissingVersionSaysWhichOne()
}//end class
