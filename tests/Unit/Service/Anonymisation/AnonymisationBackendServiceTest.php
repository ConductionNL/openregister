<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService}.
 *
 * Covers the effectiveMethod precedence rule, first-run auto-select, ExApp
 * detection via IAppManager, and probe caching. HTTP-based Presidio probing is
 * exercised only via the not-configured branch; reachable-backend assertions use
 * the AppAPI-backed openanonymiser path so no HTTP client mocking is required.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-29-anonymiser-backend-selection/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendCollaborators;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendPlatform;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * AnonymisationBackendServiceTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AnonymisationBackendServiceTest extends TestCase {
	private IAppManager&MockObject $appManager;
	private IAppConfig&MockObject $appConfig;
	private ICacheFactory&MockObject $cacheFactory;
	private ICache&MockObject $cache;
	private IClientService&MockObject $clientService;
	private FileSettingsHandler&MockObject $fileSettingsHandler;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cache = $this->createMock(ICache::class);
		$this->clientService = $this->createMock(IClientService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->fileSettingsHandler = $this->getMockBuilder(FileSettingsHandler::class)
			->disableOriginalConstructor()
			->onlyMethods(['getFileSettingsOnly'])
			->getMock();

		$this->cacheFactory->method('createDistributed')->willReturn($this->cache);
		$this->appConfig->method('getValueInt')->willReturn(60);

		// Default: cache miss so probes run fresh.
		$this->cache->method('get')->willReturn(null);
	}

	/**
	 * Build the service with the configured mocks.
	 */
	private function makeService(): AnonymisationBackendService {
		return new AnonymisationBackendService(
			new AnonymisationBackendPlatform($this->appManager, $this->appConfig, $this->cacheFactory, $this->clientService),
			new AnonymisationBackendCollaborators(
				$this->fileSettingsHandler,
				$this->logger,
				$this->createMock(\OCA\OpenRegister\Service\Connection\ConnectionReporter::class),
				new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion()
			)
		);
	}

	/**
	 * Stub the stored file settings blob.
	 *
	 * @param array<string, mixed> $overrides Settings to merge over the defaults.
	 */
	private function withSettings(array $overrides = []): void {
		$defaults = [
			'entityRecognitionEnabled' => true,
			'entityRecognitionMethod' => BackendState::METHOD_AUTO,
			'presidioApiEndpoint' => '',
		];
		$this->fileSettingsHandler->method('getFileSettingsOnly')->willReturn(array_merge($defaults, $overrides));
	}

	/**
	 * Drive IAppManager so OpenAnonymiser is detected as enabled.
	 */
	private function exAppEnabled(bool $full = true, bool $light = false): void {
		$this->appManager->method('isEnabledForUser')->willReturnCallback(
			static function (string $appId) use ($full, $light): bool {
				return match ($appId) {
					'app_api' => true,
					'openanonymiser' => $full,
					'openanonymiser_light' => $light,
					default => false,
				};
			}
		);
	}

	public function testEffectiveMethodIsRegexWhenDisabled(): void {
		$this->withSettings(['entityRecognitionEnabled' => false, 'entityRecognitionMethod' => BackendState::METHOD_HYBRID]);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		$this->assertFalse($state->recognitionEnabled);
		$this->assertSame(BackendState::METHOD_REGEX, $state->effectiveMethod);
	}

	public function testActiveRegexResolvesToRegex(): void {
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_REGEX]);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		$this->assertSame(BackendState::METHOD_REGEX, $state->activeMethod);
		$this->assertSame(BackendState::METHOD_REGEX, $state->effectiveMethod);
	}

	public function testAvailableBackendPassesThrough(): void {
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_OPENANONYMISER]);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		$this->assertSame(BackendState::METHOD_OPENANONYMISER, $state->activeMethod);
		$this->assertSame(BackendState::METHOD_OPENANONYMISER, $state->effectiveMethod);
		$this->assertTrue($state->backends[BackendState::METHOD_OPENANONYMISER]->available);
		$this->assertTrue($state->backends[BackendState::METHOD_OPENANONYMISER]->configured);
		// The regex fallback is always there for an in-process consumer to count on.
		$this->assertTrue($state->backends[BackendState::METHOD_REGEX]->available);
	}

	public function testUnreachableBackendFallsThroughToRegex(): void {
		// Presidio selected but no endpoint configured => not available.
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_PRESIDIO, 'presidioApiEndpoint' => '']);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		// Operator intent preserved in activeMethod, but effective falls through.
		$this->assertSame(BackendState::METHOD_PRESIDIO, $state->activeMethod);
		$this->assertSame(BackendState::METHOD_REGEX, $state->effectiveMethod);
	}

	/**
	 * An endpoint that is set but does not answer reads as configured and unavailable, and the cached probe says why.
	 *
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#scenario-a-configured-but-unreachable-backend-is-distinguished-from-an-unconfigured-one
	 */
	public function testAConfiguredButUnreachableBackendIsDistinguishedFromAnUnconfiguredOne(): void {
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_PRESIDIO, 'presidioApiEndpoint' => 'http://presidio.gone:8080']);
		$this->exAppEnabled();
		$client = $this->createMock(\OCP\Http\Client\IClient::class);
		$client->method('get')->willThrowException(new \RuntimeException('Could not resolve host: presidio.gone'));
		$this->clientService->method('newClient')->willReturn($client);
		$cached = [];
		$this->cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value) use (&$cached): bool {
				$cached[$key] = $value;
				return true;
			}
		);

		$state = $this->makeService()->getState();

		$presidio = $state->backends[BackendState::METHOD_PRESIDIO];
		$this->assertTrue($presidio->configured, 'an endpoint is set');
		$this->assertFalse($presidio->available, 'but it does not answer');
		$this->assertStringContainsString(ProbeResult::ERROR_DNS_ERROR, json_encode($cached), 'the cached probe holds the reason');
	}

	public function testHybridDegradesWhenComposedBackendUnavailable(): void {
		// Hybrid needs presidio; with no presidio endpoint, hybrid is unavailable.
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_HYBRID, 'presidioApiEndpoint' => '']);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		$this->assertFalse($state->backends[BackendState::METHOD_HYBRID]->available);
		$this->assertSame(BackendState::METHOD_REGEX, $state->effectiveMethod);
	}

	public function testAutoResolvesToOpenAnonymiserWhenDetected(): void {
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_AUTO]);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		$this->assertSame(BackendState::METHOD_OPENANONYMISER, $state->activeMethod);
		$this->assertSame(BackendState::METHOD_OPENANONYMISER, $state->effectiveMethod);
	}

	public function testAutoFallsBackToRegexWhenNoExApp(): void {
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_AUTO]);
		// AppAPI present but no ExApp enabled or installed.
		$this->appManager->method('isEnabledForUser')->willReturnMap([
			['app_api', null, true],
			['openanonymiser', null, false],
			['openanonymiser_light', null, false],
		]);
		$this->appManager->method('isInstalled')->willReturn(false);

		$state = $this->makeService()->getState();

		$this->assertSame(BackendState::METHOD_REGEX, $state->activeMethod);
		$this->assertSame(BackendState::METHOD_REGEX, $state->effectiveMethod);
	}

	public function testLegacyStoredMethodPreserved(): void {
		// A legacy install with a concrete stored method keeps it (no auto resolution).
		$this->withSettings(['entityRecognitionMethod' => BackendState::METHOD_OPENANONYMISER]);
		$this->exAppEnabled();

		$state = $this->makeService()->getState();

		$this->assertSame(BackendState::METHOD_OPENANONYMISER, $state->activeMethod);
	}

	public function testDetectionExAppNotInstalled(): void {
		$this->withSettings();
		$this->appManager->method('isEnabledForUser')->willReturnMap([
			['app_api', null, true],
			['openanonymiser', null, false],
			['openanonymiser_light', null, false],
		]);
		$this->appManager->method('isInstalled')->willReturn(false);

		$probe = $this->makeService()->testConnection(BackendState::METHOD_OPENANONYMISER);

		$this->assertFalse($probe->reachable);
		$this->assertSame(ProbeResult::ERROR_EXAPP_NOT_INSTALLED, $probe->error);
	}

	public function testDetectionExAppDisabled(): void {
		$this->withSettings();
		$this->appManager->method('isEnabledForUser')->willReturnMap([
			['app_api', null, true],
			['openanonymiser', null, false],
			['openanonymiser_light', null, false],
		]);
		// Installed on disk but not enabled => disabled.
		$this->appManager->method('isInstalled')->willReturnMap([
			['openanonymiser', true],
			['openanonymiser_light', false],
		]);

		$probe = $this->makeService()->testConnection(BackendState::METHOD_OPENANONYMISER);

		$this->assertSame(ProbeResult::ERROR_EXAPP_DISABLED, $probe->error);
	}

	/**
	 * TEST CONNECTION FOR `regex` IS A TRIVIAL SUCCESS: the in-process method
	 * is reachable at once, with no error, zero latency and a probe time.
	 *
	 * @return void
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#scenario-test-connection-for-regex-is-a-trivial-success
	 */
	public function testTestConnectionForRegexIsATrivialSuccess(): void {
		$this->withSettings();

		$probe = $this->makeService()->testConnection(BackendState::METHOD_REGEX);

		$this->assertTrue($probe->reachable);
		$this->assertNull($probe->error);
		$this->assertSame(0, $probe->latencyMs);
		$this->assertNotSame('', $probe->probedAt);
	}//end testTestConnectionForRegexIsATrivialSuccess()

	public function testDetectionAppApiMissing(): void {
		$this->withSettings();
		$this->appManager->method('isEnabledForUser')->willReturnMap([
			['app_api', null, false],
		]);

		$probe = $this->makeService()->testConnection(BackendState::METHOD_OPENANONYMISER);

		$this->assertFalse($probe->reachable);
		$this->assertSame(ProbeResult::ERROR_APPAPI_MISSING, $probe->error);
	}

	public function testFullVariantPreferredOverLight(): void {
		$this->withSettings();
		// Both enabled; detection must still report reachable (full preferred).
		$this->exAppEnabled(full: true, light: true);

		$probe = $this->makeService()->testConnection(BackendState::METHOD_OPENANONYMISER);

		$this->assertTrue($probe->reachable);
		$this->assertNull($probe->error);
	}

	public function testCachedResultIsReusedWithinTtl(): void {
		$this->withSettings();
		// AppAPI missing would normally yield appapi_missing, but a cached hit must win.
		$this->appManager->method('isEnabledForUser')->willReturn(false);

		$cached = json_encode([
			'reachable' => true,
			'latencyMs' => 12,
			'error' => null,
			'probedAt' => '2026-06-15T00:00:00+00:00',
		]);

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->with(BackendState::METHOD_OPENANONYMISER)->willReturn($cached);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$service = new AnonymisationBackendService(
			new AnonymisationBackendPlatform($this->appManager, $this->appConfig, $cacheFactory, $this->clientService),
			new AnonymisationBackendCollaborators(
				$this->fileSettingsHandler,
				$this->logger,
				$this->createMock(\OCA\OpenRegister\Service\Connection\ConnectionReporter::class),
				new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion()
			)
		);

		$probe = $service->probe(BackendState::METHOD_OPENANONYMISER);

		$this->assertTrue($probe->reachable);
		$this->assertSame(12, $probe->latencyMs);
	}

	public function testExpiredCacheTriggersFreshProbeAndWriteBack(): void {
		$this->withSettings();
		$this->exAppEnabled();

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		// Fresh probe result MUST be written back.
		$cache->expects($this->atLeastOnce())->method('set');
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$service = new AnonymisationBackendService(
			new AnonymisationBackendPlatform($this->appManager, $this->appConfig, $cacheFactory, $this->clientService),
			new AnonymisationBackendCollaborators(
				$this->fileSettingsHandler,
				$this->logger,
				$this->createMock(\OCA\OpenRegister\Service\Connection\ConnectionReporter::class),
				new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion()
			)
		);

		$probe = $service->probe(BackendState::METHOD_OPENANONYMISER);

		$this->assertTrue($probe->reachable);
	}

	public function testTestConnectionBypassesCache(): void {
		$this->withSettings();
		$this->exAppEnabled();

		$cached = json_encode([
			'reachable' => false,
			'latencyMs' => null,
			'error' => ProbeResult::ERROR_APPAPI_MISSING,
			'probedAt' => '2026-06-15T00:00:00+00:00',
		]);

		$cache = $this->createMock(ICache::class);
		// Even with a stale cached failure, testConnection must probe fresh.
		$cache->method('get')->willReturn($cached);
		$cache->expects($this->atLeastOnce())->method('set');
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$service = new AnonymisationBackendService(
			new AnonymisationBackendPlatform($this->appManager, $this->appConfig, $cacheFactory, $this->clientService),
			new AnonymisationBackendCollaborators(
				$this->fileSettingsHandler,
				$this->logger,
				$this->createMock(\OCA\OpenRegister\Service\Connection\ConnectionReporter::class),
				new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion()
			)
		);

		$probe = $service->testConnection(BackendState::METHOD_OPENANONYMISER);

		$this->assertTrue($probe->reachable);
		$this->assertNull($probe->error);
	}

	/**
	 * A service whose reporter records what it is told.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $reports Collects the reports.
	 *
	 * @return AnonymisationBackendService
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md
	 */
	private function serviceReportingTo(array &$reports): AnonymisationBackendService {
		$reporter = $this->getMockBuilder(\OCA\OpenRegister\Service\Connection\ConnectionReporter::class)
			->disableOriginalConstructor()
			->onlyMethods(['report'])
			->getMock();
		$reporter->method('report')->willReturnCallback(
			static function (string $key, string $status, string $message = '') use (&$reports): bool {
				$reports[] = [$key, $status, $message];
				return true;
			}
		);

		return new AnonymisationBackendService(
			new AnonymisationBackendPlatform(appManager: $this->appManager, appConfig: $this->appConfig, cacheFactory: $this->cacheFactory, clientService: $this->clientService),
			new AnonymisationBackendCollaborators(
				fileSettingsHandler: $this->fileSettingsHandler,
				logger: $this->logger,
				connectionReporter: $reporter,
				patterns: new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion(),
			)
		);
	}

	/**
	 * An OpenAnonymiser test that finds the ExApp reports configured.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md
	 */
	public function testAnOpenAnonymiserTestThatFindsTheExAppReportsConfigured(): void {
		$this->withSettings();
		$this->exAppEnabled();
		$reports = [];

		$this->serviceReportingTo(reports: $reports)->testConnection(method: BackendState::METHOD_OPENANONYMISER);

		$this->assertCount(1, $reports);
		$this->assertSame(['anonymiser', 'configured'], array_slice($reports[0], 0, 2));
	}

	/**
	 * An OpenAnonymiser test without the ExApp reports unconfigured with the next step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md
	 */
	public function testAnOpenAnonymiserTestWithoutTheExAppReportsUnconfigured(): void {
		$this->withSettings();
		$this->exAppEnabled(full: false, light: false);
		$reports = [];

		$this->serviceReportingTo(reports: $reports)->testConnection(method: BackendState::METHOD_OPENANONYMISER);

		$this->assertSame(['anonymiser', 'unconfigured'], array_slice($reports[0], 0, 2));
		$this->assertStringContainsString('ExApp', $reports[0][2]);
	}

	/**
	 * A test of another backend, and a cached probe, report nothing.
	 *
	 * The cached probe runs on page loads; a report there would write integriq's row on every one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md
	 */
	public function testOnlyTheOpenAnonymiserTestReports(): void {
		$this->withSettings();
		$this->exAppEnabled();
		$reports = [];
		$service = $this->serviceReportingTo(reports: $reports);

		$service->testConnection(method: BackendState::METHOD_REGEX);
		$service->probe(method: BackendState::METHOD_OPENANONYMISER);
		$service->getState();

		$this->assertSame([], $reports);
	}

	/**
	 * Every OpenAnonymiser outcome is reported with its status and its exact message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md
	 */
	public function testEveryOpenAnonymiserOutcomeIsReportedWithItsMessage(): void {
		$this->withSettings();
		$reports = [];
		$service = $this->serviceReportingTo(reports: $reports);
		$property = new \ReflectionProperty($service, 'openAnonymiserReport');
		$report   = $property->getValue($service);

		$outcomes = [
			new ProbeResult(reachable: true, latencyMs: 0, error: null, probedAt: 'now'),
			new ProbeResult(reachable: false, latencyMs: null, error: ProbeResult::ERROR_APPAPI_MISSING, probedAt: 'now'),
			new ProbeResult(reachable: false, latencyMs: null, error: ProbeResult::ERROR_EXAPP_NOT_INSTALLED, probedAt: 'now'),
			new ProbeResult(reachable: false, latencyMs: null, error: ProbeResult::ERROR_EXAPP_DISABLED, probedAt: 'now'),
			new ProbeResult(reachable: false, latencyMs: 12, error: ProbeResult::ERROR_HTTP_5XX, probedAt: 'now'),
			new ProbeResult(reachable: false, latencyMs: null, error: null, probedAt: 'now'),
		];
		foreach ($outcomes as $outcome) {
			$report->report(result: $outcome);
		}

		$this->assertSame(
			[
				['anonymiser', 'configured', 'The OpenAnonymiser ExApp is enabled and detected through AppAPI.'],
				['anonymiser', 'unconfigured', 'AppAPI is not installed. Install AppAPI, then the OpenAnonymiser ExApp.'],
				['anonymiser', 'unconfigured', 'The OpenAnonymiser ExApp is not installed. Install it through AppAPI.'],
				['anonymiser', 'unconfigured', 'The OpenAnonymiser ExApp is installed and disabled. Enable it through AppAPI.'],
				['anonymiser', 'error', 'The OpenAnonymiser connection test failed: ' . ProbeResult::ERROR_HTTP_5XX . '.'],
				['anonymiser', 'error', 'The OpenAnonymiser connection test failed: unknown error.'],
			],
			$reports
		);
	}
}
