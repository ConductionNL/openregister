<?php

/**
 * The anonymisation backend's quiet edges: no cache backend, an unknown stored method, the hybrid probe.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendCollaborators;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendPlatform;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use OCA\OpenRegister\Service\Connection\ConnectionReporter;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OpenAnonymiserConnectionReport::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersionHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersionReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResult::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResultCache::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\BackendStatement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\BackendInfo::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\BackendState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorEvaluationStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersion::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Anonymisation\OpenAnonymiserExApp::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Anonymisation\PresidioHealthProbe::class)]
class AnonymisationBackendQuietEdgesTest extends TestCase {

	/**
	 * The log lines, as "level message".
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * A cache factory that throws leaves the service working uncached, with one warning.
	 *
	 * @return void
	 */
	public function testAMissingCacheBackendIsLoggedAndTheServiceStillProbes(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willThrowException(new RuntimeException('redis down'));

		$service = $this->service(settings: ['presidioApiEndpoint' => ''], cacheFactory: $factory);
		$probe   = $service->probe(BackendState::METHOD_REGEX);

		$this->assertTrue($probe->reachable);
		$this->assertSame(['warning [AnonymisationBackendService] cache backend unavailable: redis down'], $this->logged);
	}//end testAMissingCacheBackendIsLoggedAndTheServiceStillProbes()

	/**
	 * A stored method the service does not know is read as regex, for active and effective alike.
	 *
	 * @return void
	 */
	public function testAnUnknownStoredMethodIsRegex(): void {
		$state = $this->service(settings: ['entityRecognitionEnabled' => true, 'entityRecognitionMethod' => 'spacy'])->getState();

		$this->assertSame(BackendState::METHOD_REGEX, $state->activeMethod);
		$this->assertSame(BackendState::METHOD_REGEX, $state->effectiveMethod);
	}//end testAnUnknownStoredMethodIsRegex()

	/**
	 * The hybrid probe is reachable only when regex, Presidio and the ExApp all are; it carries no latency.
	 *
	 * @return void
	 */
	public function testHybridIsReachableWhenEveryComposedBackendIs(): void {
		$probe = $this->service(settings: ['presidioApiEndpoint' => 'http://presidio'], presidioStatus: 200, exApp: true)
			->testConnection(BackendState::METHOD_HYBRID);

		$this->assertTrue($probe->reachable);
		$this->assertNull($probe->latencyMs);
		$this->assertNull($probe->error);
	}//end testHybridIsReachableWhenEveryComposedBackendIs()

	/**
	 * Without Presidio the hybrid probe carries Presidio's error.
	 *
	 * @return void
	 */
	public function testHybridCarriesPresidiosError(): void {
		$probe = $this->service(settings: ['presidioApiEndpoint' => 'http://presidio'], presidioStatus: 503, exApp: true)
			->testConnection(BackendState::METHOD_HYBRID);

		$this->assertFalse($probe->reachable);
		$this->assertNull($probe->latencyMs);
		$this->assertSame(ProbeResult::ERROR_HTTP_5XX, $probe->error);
	}//end testHybridCarriesPresidiosError()

	/**
	 * When Presidio and the ExApp both fail, Presidio's error is the one carried.
	 *
	 * @return void
	 */
	public function testHybridPrefersPresidiosErrorOverTheExApps(): void {
		$probe = $this->service(settings: ['presidioApiEndpoint' => 'http://presidio'], presidioStatus: 503, exApp: false)
			->testConnection(BackendState::METHOD_HYBRID);

		$this->assertFalse($probe->reachable);
		$this->assertSame(ProbeResult::ERROR_HTTP_5XX, $probe->error);
	}//end testHybridPrefersPresidiosErrorOverTheExApps()

	/**
	 * With Presidio healthy but no ExApp the hybrid probe carries the ExApp's error.
	 *
	 * @return void
	 */
	public function testHybridCarriesTheExAppsErrorWhenPresidioIsFine(): void {
		$service  = $this->service(settings: ['presidioApiEndpoint' => 'http://presidio'], presidioStatus: 200, exApp: false);
		$expected = $service->testConnection(BackendState::METHOD_OPENANONYMISER);
		$probe    = $service->testConnection(BackendState::METHOD_HYBRID);

		$this->assertFalse($expected->reachable);
		$this->assertNotNull($expected->error);
		$this->assertFalse($probe->reachable);
		$this->assertSame($expected->error, $probe->error);
	}//end testHybridCarriesTheExAppsErrorWhenPresidioIsFine()

	/**
	 * The LLM method and an unknown one are not configured.
	 *
	 * @return void
	 */
	public function testLlmAndAnUnknownMethodAreNotConfigured(): void {
		$service = $this->service(settings: []);

		foreach ([BackendState::METHOD_LLM, 'spacy'] as $method) {
			$probe = $service->testConnection($method);
			$this->assertFalse($probe->reachable, $method);
			$this->assertNull($probe->latencyMs, $method);
			$this->assertSame(ProbeResult::ERROR_NOT_CONFIGURED, $probe->error, $method);
		}
	}//end testLlmAndAnUnknownMethodAreNotConfigured()

	/**
	 * Which backends report as configured: regex always, the ExApp when it is found,
	 * Presidio with an endpoint, and LLM never.
	 *
	 * @return void
	 */
	public function testEachBackendReportsWhetherItIsConfigured(): void {
		$withAll = $this->service(settings: ['presidioApiEndpoint' => 'http://presidio'], presidioStatus: 503, exApp: true)
			->getState()->backends;
		$this->assertTrue($withAll[BackendState::METHOD_REGEX]->configured);
		$this->assertTrue($withAll[BackendState::METHOD_OPENANONYMISER]->configured);
		$this->assertTrue($withAll[BackendState::METHOD_PRESIDIO]->configured);
		$this->assertFalse($withAll[BackendState::METHOD_LLM]->configured);

		$withNone = $this->service(settings: ['presidioApiEndpoint' => ''], exApp: false)->getState()->backends;
		$this->assertTrue($withNone[BackendState::METHOD_REGEX]->configured);
		$this->assertFalse($withNone[BackendState::METHOD_OPENANONYMISER]->configured);
		$this->assertFalse($withNone[BackendState::METHOD_PRESIDIO]->configured);
		$this->assertFalse($withNone[BackendState::METHOD_LLM]->configured);
	}//end testEachBackendReportsWhetherItIsConfigured()

	/**
	 * Build the service.
	 *
	 * @param array<string, mixed> $settings       The stored file settings.
	 * @param ICacheFactory|null   $cacheFactory   The cache factory (null: one that hands back an empty cache).
	 * @param int                  $presidioStatus What Presidio's health check answers.
	 * @param bool                 $exApp          Whether AppAPI and the full OpenAnonymiser ExApp are enabled.
	 *
	 * @return AnonymisationBackendService
	 */
	private function service(array $settings, ?ICacheFactory $cacheFactory=null, int $presidioStatus=200, bool $exApp=false): AnonymisationBackendService {
		if ($cacheFactory === null) {
			$cache = $this->createMock(ICache::class);
			$cache->method('get')->willReturn(null);
			$cacheFactory = $this->createMock(ICacheFactory::class);
			$cacheFactory->method('createDistributed')->willReturn($cache);
		}

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturnCallback(
			static fn (string $appId): bool => $exApp === true && in_array($appId, ['app_api', 'openanonymiser'], true)
		);

		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($presidioStatus);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(60);

		$fileSettings = $this->getMockBuilder(FileSettingsHandler::class)->disableOriginalConstructor()->onlyMethods(['getFileSettingsOnly'])->getMock();
		$fileSettings->method('getFileSettingsOnly')->willReturn($settings);

		$logged = &$this->logged;
		$logger = new class ($logged) extends AbstractLogger {
			/**
			 * @param list<string> $logged The collected lines.
			 */
			public function __construct(private array &$logged) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->logged[] = $level.' '.$message;
			}
		};

		return new AnonymisationBackendService(
			new AnonymisationBackendPlatform($appManager, $appConfig, $cacheFactory, $clients),
			new AnonymisationBackendCollaborators(
				$fileSettings,
				$logger,
				$this->createMock(ConnectionReporter::class),
				new \OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion()
			)
		);
	}//end service()
}//end class
