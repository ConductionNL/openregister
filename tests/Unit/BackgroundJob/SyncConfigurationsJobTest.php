<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\OpenRegister\Tests\Support\AppImportArgs;
use Exception;
use GuzzleHttp\Client;
use OCA\OpenRegister\BackgroundJob\SyncConfigurationsJob;
use OCA\OpenRegister\Db\ConfigurationSyncResult;
use OCA\OpenRegister\Service\Config\ConfigurationRecords;
use OCA\OpenRegister\Service\Config\ConfigurationGitSources;
use OCA\OpenRegister\Service\Config\ConfigurationSourceFetcher;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use OCA\OpenRegister\Service\ConfigurationService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;

class SyncConfigurationsJobTest extends TestCase {
	private SyncConfigurationsJob $job;
	private ConfigurationMapper&MockObject $configurationMapper;
	private ConfigurationService&MockObject $configurationService;
	private GitHubHandler&MockObject $githubService;
	private GitLabHandler&MockObject $gitlabService;
	private Client&MockObject $httpClient;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime());
		$this->configurationMapper = $this->createMock(ConfigurationMapper::class);
		$this->configurationService = $this->createMock(ConfigurationService::class);
		$this->githubService = $this->createMock(GitHubHandler::class);
		$this->gitlabService = $this->createMock(GitLabHandler::class);
		$this->httpClient = $this->createMock(Client::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->job = new SyncConfigurationsJob(
			$timeFactory,
			new ConfigurationRecords($this->configurationMapper, $this->configurationService),
			new ConfigurationSourceFetcher(new ConfigurationGitSources($this->githubService, $this->gitlabService), $this->httpClient),
			$this->logger,
		);
	}

	private function runJob($argument = null): void {
		$reflection = new \ReflectionClass($this->job);
		$method = $reflection->getMethod('run');
		$method->setAccessible(true);
		$method->invoke($this->job, $argument);
	}

	/**
	 * Create a Configuration entity with properties set via setters.
	 *
	 * Uses real Configuration entity instances since Nextcloud Entity __call magic
	 * prevents PHPUnit from mocking getters.
	 */
	private function createConfigEntity(array $overrides = []): Configuration {
		$config = new Configuration();

		$config->setId($overrides['id'] ?? 1);

		$config->setTitle($overrides['title'] ?? 'Test Config');
		$config->setSourceType($overrides['sourceType'] ?? 'github');
		$config->setGithubRepo($overrides['githubRepo'] ?? 'owner/repo');
		$config->setGithubBranch($overrides['githubBranch'] ?? 'main');
		$config->setGithubPath($overrides['githubPath'] ?? 'config.json');
		$config->setSourceUrl($overrides['sourceUrl'] ?? 'https://example.com/config.json');
		$config->setApp(array_key_exists('app', $overrides) ? $overrides['app'] : 'testapp');
		$config->setVersion(array_key_exists('version', $overrides) ? $overrides['version'] : '2.0.0');
		$config->setSyncInterval($overrides['syncInterval'] ?? 1);

		if (array_key_exists('lastSyncDate', $overrides)) {
			$config->setLastSyncDate($overrides['lastSyncDate']);
		}

		return $config;
	}

	public function testConstructorSetsInterval(): void {
		$reflection = new \ReflectionClass($this->job);
		$property = $reflection->getProperty('interval');
		$property->setAccessible(true);

		$this->assertEquals(3600, $property->getValue($this->job));
	}

	public function testRunWithNoConfigurations(): void {
		$this->configurationMapper->expects($this->once())
			->method('findBySyncEnabled')
			->willReturn([]);

		$this->configurationService->expects($this->never())->method('importApp');

		$this->runJob(null);
	}

	public function testRunWithNeverSyncedConfigurationSyncsFromGitHub(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'lastSyncDate' => null,
			'sourceType' => 'github',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$configData = [
			'x-openregister' => ['app' => 'myapp'],
			'info' => ['version' => '1.2.0'],
		];

		$this->githubService->expects($this->once())
			->method('getFileContent')
			->with(new GitHubFileLocation(owner: 'owner', repo: 'repo', path: 'config.json', branch: 'main'))
			->willReturn($configData);

		$this->configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching('myapp', $configData, '1.2.0', true));

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->runJob(null);
	}

	public function testRunRefusesASyncedDocumentThatDeclaresElevate(): void {
		$config = $this->createConfigEntity(['id' => 1, 'lastSyncDate' => null, 'sourceType' => 'github']);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->githubService->method('getFileContent')->willReturn([
			'components' => [
				'schemas' => [
					'case' => ['configuration' => ['x-openregister-action' => ['close' => ['elevate' => [['register' => '*', 'schema' => '*', 'verbs' => ['update']]]]]]],
				],
			],
		]);

		$this->configurationService->expects($this->never())->method('importApp');

		$this->runJob(null);
	}

	public function testRunRefusesASyncedDocumentThatDeclaresElevateAtTheSchemaTopLevel(): void {
		$config = $this->createConfigEntity(['id' => 1, 'lastSyncDate' => null, 'sourceType' => 'github']);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		// Schema::hydrate() folds a top-level x-openregister-* block into configuration, so this shape declares it too.
		$this->githubService->method('getFileContent')->willReturn([
			'components' => [
				'schemas' => [
					'case' => [
						'configuration'          => ['x-openregister-action' => ['open' => ['label' => 'Open']]],
						'x-openregister-action' => ['close' => ['elevate' => [['register' => '*', 'schema' => '*', 'verbs' => ['update']]]]],
					],
				],
			],
		]);

		$this->configurationService->expects($this->never())->method('importApp');

		$this->runJob(null);
	}

	public function testRunRefusesASyncedDocumentWhoseJsonConfigurationDeclaresElevate(): void {
		$config = $this->createConfigEntity(['id' => 1, 'lastSyncDate' => null, 'sourceType' => 'github']);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->githubService->method('getFileContent')->willReturn([
			'components' => [
				'schemas' => [
					'case' => ['configuration' => json_encode(['x-openregister-action' => ['close' => ['elevate' => [['register' => '*', 'schema' => '*', 'verbs' => ['update']]]]]])],
				],
			],
		]);

		$this->configurationService->expects($this->never())->method('importApp');

		$this->runJob(null);
	}

	public function testTheElevationCheckReadsTheActionBlockTheActionReaderReads(): void {
		$restated = (new \ReflectionClassConstant(SyncConfigurationsJob::class, 'ACTION_BLOCK'))->getValue();

		$this->assertSame(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::ACTION_BLOCK, $restated);
	}

	public function testRunImportsASyncedDocumentWithActionsWithoutElevate(): void {
		$config = $this->createConfigEntity(['id' => 1, 'lastSyncDate' => null, 'sourceType' => 'github']);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->githubService->method('getFileContent')->willReturn([
			'components' => ['schemas' => ['case' => ['configuration' => ['x-openregister-action' => ['close' => ['label' => 'Close']]]]]],
		]);

		$this->configurationService->expects($this->once())->method('importApp');

		$this->runJob(null);
	}

	/**
	 * Shapes the elevation check cannot read are not an elevation: the document is imported.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function documentsWithoutAReadableActionBlock(): array {
		return [
			'schemas is not a list'          => [['components' => ['schemas' => 'none']]],
			'a schema is not an object'      => [['components' => ['schemas' => ['case' => 'case.json']]]],
			'configuration is not an object' => [['components' => ['schemas' => ['case' => ['configuration' => 5]]]]],
			'the action block is a string'   => [['components' => ['schemas' => ['case' => ['configuration' => ['x-openregister-action' => 'close']]]]]],
		];
	}

	/**
	 * A document whose action block cannot be read as actions is imported, not refused.
	 *
	 * @param array<string, mixed> $document The synced document.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('documentsWithoutAReadableActionBlock')]
	public function testRunImportsADocumentWithoutAReadableActionBlock(array $document): void {
		$config = $this->createConfigEntity(['id' => 1, 'lastSyncDate' => null, 'sourceType' => 'github']);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);
		$this->githubService->method('getFileContent')->willReturn($document);

		$this->configurationService->expects($this->once())->method('importApp');

		$this->runJob(null);
	}

	public function testRunSkipsConfigurationNotDueForSync(): void {
		$config = $this->createConfigEntity([
			'lastSyncDate' => new DateTime(),
			'syncInterval' => 24, // 24 hours
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->githubService->expects($this->never())->method('getFileContent');
		$this->configurationService->expects($this->never())->method('importApp');

		$this->runJob(null);
	}

	public function testRunSyncsDueConfiguration(): void {
		$oldDate = new DateTime();
		$oldDate->modify('-25 hours');

		$config = $this->createConfigEntity([
			'lastSyncDate' => $oldDate,
			'syncInterval' => 24,
			'sourceType' => 'github',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->githubService->expects($this->once())
			->method('getFileContent')
			->willReturn(['x-openregister' => ['app' => 'myapp'], 'info' => ['version' => '1.0.0']]);

		$this->configurationService->expects($this->once())->method('importApp');

		$this->runJob(null);
	}

	public function testRunSyncsFromGitLab(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'gitlab',
			'sourceUrl' => 'https://gitlab.com/myns/myproj/-/blob/main/path/to/config.json',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->gitlabService->expects($this->once())
			->method('getProjectByPath')
			->with('myns', 'myproj')
			->willReturn(['id' => 42]);

		$configData = [
			'x-openregister' => ['app' => 'glapp'],
			'info' => ['version' => '3.0.0'],
		];
		$this->gitlabService->expects($this->once())
			->method('getFileContent')
			->with(42, 'path/to/config.json', 'main')
			->willReturn($configData);

		$this->configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching('glapp', $configData, '3.0.0', true));

		$this->runJob(null);
	}

	public function testRunGitLabInvalidUrlThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'gitlab',
			'sourceUrl' => 'https://not-gitlab.com/something',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunGitLabEmptySourceUrlThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'gitlab',
			'sourceUrl' => '',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunSyncsFromUrl(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'url',
			'sourceUrl' => 'https://example.com/config.json',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$body = $this->createMock(StreamInterface::class);
		$body->method('getContents')->willReturn(json_encode([
			'x-openregister' => ['app' => 'urlapp'],
			'info' => ['version' => '2.0.0'],
		]));

		$response = $this->createMock(ResponseInterface::class);
		$response->method('getBody')->willReturn($body);

		$this->httpClient->expects($this->once())
			->method('request')
			->with('GET', 'https://example.com/config.json')
			->willReturn($response);

		$this->configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching('urlapp', $this->isArray(), '2.0.0', true));

		$this->runJob(null);
	}

	public function testRunUrlEmptySourceUrlThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'url',
			'sourceUrl' => '',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunUrlInvalidJsonThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'url',
			'sourceUrl' => 'https://example.com/bad.json',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$body = $this->createMock(StreamInterface::class);
		$body->method('getContents')->willReturn('not valid json{{{');

		$response = $this->createMock(ResponseInterface::class);
		$response->method('getBody')->willReturn($body);

		$this->httpClient->method('request')->willReturn($response);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunSyncsFromLocal(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'local',
			'sourceUrl' => '/path/to/local/config.json',
			'app' => 'localapp',
			'version' => '5.0.0',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationService->expects($this->once())
			->method('importFromFilePath')
			->with('localapp', '/path/to/local/config.json', '5.0.0', true);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->runJob(null);
	}

	public function testRunLocalEmptySourceUrlThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'local',
			'sourceUrl' => '',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunUnsupportedSourceTypeThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'ftp',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunGitHubEmptyRepoThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'github',
			'githubRepo' => '',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunGitHubEmptyPathThrows(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'github',
			'githubRepo' => 'owner/repo',
			'githubPath' => '',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationMapper->expects($this->once())
			->method('updateSyncStatus');

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->runJob(null);
	}

	public function testRunGitHubNullBranchDefaultsToMain(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'github',
			'githubBranch' => null,
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->githubService->expects($this->once())
			->method('getFileContent')
			->with(new GitHubFileLocation(owner: 'owner', repo: 'repo', path: 'config.json', branch: 'main'))
			->willReturn(['info' => ['version' => '1.0.0']]);

		$this->configurationService->expects($this->once())->method('importApp');

		$this->runJob(null);
	}

	public function testRunGitHubFallbackAppId(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'github',
			'app' => 'fallbackapp',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		// No x-openregister.app in response, falls back to config->getApp()
		$this->githubService->method('getFileContent')
			->willReturn(['info' => ['version' => '1.0.0']]);

		$this->configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching('fallbackapp', $this->anything(), '1.0.0', true));

		$this->runJob(null);
	}

	public function testRunGitHubFallbackVersion(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'github',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		// No info.version, but has x-openregister.version
		$this->githubService->method('getFileContent')
			->willReturn(['x-openregister' => ['app' => 'a', 'version' => '9.9.9']]);

		$this->configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching('a', $this->anything(), '9.9.9', true));

		$this->runJob(null);
	}

	public function testRunGitHubDefaultVersionAndApp(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'github',
			'app' => null,
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		// No version info at all, no app
		$this->githubService->method('getFileContent')
			->willReturn([]);

		$this->configurationService->expects($this->once())
			->method('importApp')
			->with(AppImportArgs::matching('unknown', $this->anything(), '1.0.0', true));

		$this->runJob(null);
	}

	public function testRunOuterExceptionHandled(): void {
		$this->configurationMapper->method('findBySyncEnabled')
			->willThrowException(new Exception('DB down'));

		$this->logger->expects($this->atLeastOnce())
			->method('error')
			->with(
				$this->stringContains('Configuration sync job failed: DB down'),
				$this->anything()
			);

		$this->runJob(null);
	}

	public function testRunSyncStatusUpdateFailureHandled(): void {
		$config = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'ftp', // will throw unsupported
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		// The updateSyncStatus call itself also throws
		$this->configurationMapper->method('updateSyncStatus')
			->willThrowException(new Exception('Status update failed'));

		// The sync error is logged first, then the failed status update.
		$messages = [];
		$this->logger->expects($this->atLeastOnce())
			->method('error')
			->willReturnCallback(static function (string|\Stringable $message) use (&$messages): void {
				$messages[] = (string) $message;
			});

		$this->runJob(null);

		$this->assertNotEmpty(
			array_filter($messages, static fn (string $m): bool => str_contains($m, 'Failed to update sync status'))
		);
	}

	public function testRunLocalFallbackAppUnknown(): void {
		$config = $this->createConfigEntity([
			'sourceType' => 'local',
			'sourceUrl' => '/path/to/file.json',
			'app' => null,
			'version' => null,
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config]);

		$this->configurationService->expects($this->once())
			->method('importFromFilePath')
			->with('unknown', '/path/to/file.json', '1.0.0', true);

		$this->runJob(null);
	}

	public function testRunMultipleConfigurationsWithMixedResults(): void {
		$config1 = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'github',
		]);
		$config2 = $this->createConfigEntity([
			'id' => 2,
			'sourceType' => 'local',
			'sourceUrl' => '/path/file.json',
			'app' => 'app2',
			'version' => '1.0.0',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config1, $config2]);

		$this->githubService->method('getFileContent')
			->willReturn(['info' => ['version' => '1.0.0']]);

		$this->configurationService->expects($this->once())->method('importApp');
		$this->configurationService->expects($this->once())->method('importFromFilePath');

		$this->runJob(null);
	}

	public function testRunContinuesAfterSingleConfigFailure(): void {
		$config1 = $this->createConfigEntity([
			'id' => 1,
			'sourceType' => 'ftp', // unsupported, will fail
		]);
		$config2 = $this->createConfigEntity([
			'id' => 2,
			'sourceType' => 'local',
			'sourceUrl' => '/path/file.json',
			'app' => 'app2',
			'version' => '1.0.0',
		]);

		$this->configurationMapper->method('findBySyncEnabled')->willReturn([$config1, $config2]);

		// config2 should still be processed even though config1 fails
		$this->configurationService->expects($this->once())->method('importFromFilePath');

		$this->runJob(null);
	}

	/**
	 * Every source type records the sync as a success, dated now, on the synced configuration.
	 *
	 * @return void
	 */
	public function testEachSourceTypeRecordsASuccessfulSync(): void {
		$this->githubService->method('getFileContent')->willReturn(['info' => ['version' => '1.0.0']]);
		$this->gitlabService->method('getProjectByPath')->willReturn(['id' => 42]);
		$this->gitlabService->method('getFileContent')->willReturn(['info' => ['version' => '1.0.0']]);
		$body = $this->createMock(StreamInterface::class);
		$body->method('getContents')->willReturn('{"info":{"version":"1.0.0"}}');
		$response = $this->createMock(ResponseInterface::class);
		$response->method('getBody')->willReturn($body);
		$this->httpClient->method('request')->willReturn($response);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([
			$this->createConfigEntity(['id' => 11, 'sourceType' => 'github']),
			$this->createConfigEntity(['id' => 12, 'sourceType' => 'gitlab', 'sourceUrl' => 'https://gitlab.com/ns/p/-/blob/main/c.json']),
			$this->createConfigEntity(['id' => 13, 'sourceType' => 'url']),
			$this->createConfigEntity(['id' => 14, 'sourceType' => 'local', 'sourceUrl' => '/tmp/c.json']),
		]);

		$recorded = [];
		$this->configurationMapper->method('updateSyncStatus')->willReturnCallback(
			function (int $id, ConfigurationSyncResult $result) use (&$recorded) {
				$recorded[] = [$id, $result->status, abs($result->syncDate->getTimestamp() - time()) <= 5];
				return $this->createConfigEntity(['id' => $id]);
			}
		);

		$this->runJob(null);

		$this->assertSame([[11, 'success', true], [12, 'success', true], [13, 'success', true], [14, 'success', true]], $recorded);
	}

	/**
	 * A mixed run logs each step and the tally, and records a failure even when the status write fails.
	 *
	 * @return void
	 */
	public function testAMixedRunLogsEachStepAndTheTally(): void {
		$this->githubService->method('getFileContent')->willReturn(['info' => ['version' => '1.0.0']]);
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([
			$this->createConfigEntity(['id' => 1, 'title' => 'Later', 'lastSyncDate' => new DateTime(), 'syncInterval' => 24]),
			$this->createConfigEntity(['id' => 2, 'title' => 'Good', 'sourceType' => 'github']),
			$this->createConfigEntity(['id' => 3, 'title' => 'Odd', 'sourceType' => 'ftp']),
		]);
		$statuses = [];
		$this->configurationMapper->method('updateSyncStatus')->willReturnCallback(
			function (int $id, ConfigurationSyncResult $result) use (&$statuses) {
				$statuses[] = "$id {$result->status} {$result->message}";
				if ($result->status === 'failed') {
					throw new \Exception('db gone');
				}

				return $this->createConfigEntity(['id' => $id]);
			}
		);
		$lines = [];
		foreach (['info', 'error'] as $level) {
			$this->logger->method($level)->willReturnCallback(function (string $message, array $context = []) use ($level, &$lines) {
				$lines[] = $level . ' ' . $message . ' ' . basename((string)($context['file'] ?? ''));
			});
		}

		$this->runJob(null);

		$file = ' SyncConfigurationsJob.php';
		$this->assertSame(['2 success ', '3 failed Unsupported source type: ftp'], $statuses);
		$this->assertSame([
			'info [SyncConfigurationsJob] Starting configuration sync job' . $file,
			'info [SyncConfigurationsJob] Found 3 configurations with sync enabled' . $file,
			'info [SyncConfigurationsJob] Syncing configuration: Good (ID: 2)' . $file,
			'info [SyncConfigurationsJob] Successfully synced configuration Good' . $file,
			'info [SyncConfigurationsJob] Syncing configuration: Odd (ID: 3)' . $file,
			'error [SyncConfigurationsJob] Sync error: Unsupported source type: ftp' . $file,
			'error [SyncConfigurationsJob] Failed to update sync status: db gone' . $file,
			'info [SyncConfigurationsJob] Completed: 1 synced, 1 skipped, 1 failed' . $file,
		], $lines);
	}

	/**
	 * A configured GitHub branch is the one the file is read from.
	 *
	 * @return void
	 */
	public function testRunGitHubReadsTheConfiguredBranch(): void {
		$this->configurationMapper->method('findBySyncEnabled')->willReturn([
			$this->createConfigEntity(['githubRepo' => 'acme/conf', 'githubBranch' => 'release', 'githubPath' => 'c.json']),
		]);
		$this->githubService->expects($this->once())->method('getFileContent')
			->with(new GitHubFileLocation(owner: 'acme', repo: 'conf', path: 'c.json', branch: 'release'))
			->willReturn(['info' => ['version' => '1.0.0']]);

		$this->runJob(null);
	}
}
