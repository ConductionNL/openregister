<?php

/**
 * ManifestControllerGoldenTest
 *
 * Golden test pinning how the manifest endpoint loads a bundled manifest:
 * each not-found reason and its log level, the ETag and cache header, and
 * the enrichment failure body.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OC\AppFramework\Middleware\NotModifiedMiddleware;
use OCA\OpenRegister\Controller\ManifestController;
use OCA\OpenRegister\Service\ManifestService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ManifestControllerFactory;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @coversDefaultClass \OCA\OpenRegister\Controller\ManifestController
 */
class ManifestControllerGoldenTest extends TestCase {

	private ManifestService&MockObject $manifestService;

	private IAppManager&MockObject $appManager;

	private LoggerInterface&MockObject $logger;

	private ManifestController $controller;

	private string $appDir;

	protected function setUp(): void {
		$this->manifestService = $this->createMock(ManifestService::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->controller = ManifestControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->manifestService,
			$this->appManager,
			$this->logger
		);
		$this->appDir = sys_get_temp_dir() . '/manifest_golden_' . uniqid('', true);
		mkdir($this->appDir . '/src', 0777, true);
		$this->appManager->method('getAppPath')->willReturnCallback(
			fn (string $appId): string => $appId === 'gone'
				? throw new AppPathNotFoundException('no such app')
				: $this->appDir
		);
	}

	protected function tearDown(): void {
		@unlink($this->appDir . '/src/manifest.json');
		@rmdir($this->appDir . '/src');
		@rmdir($this->appDir);
	}

	private function writeManifest(string $raw): void {
		file_put_contents($this->appDir . '/src/manifest.json', $raw);
	}

	public function testAppIdWithADotIsA400(): void {
		$this->manifestService->expects($this->never())->method('getEnrichedManifest');

		$response = $this->controller->index('my.app');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Invalid app ID.'], $response->getData());
	}

	public function testUnknownAppIsA404AndLogsDebug(): void {
		$this->logger->expects($this->once())
			->method('debug')
			->with('[ManifestController] App "gone" path not found: no such app');

		$response = $this->controller->index('gone');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Manifest not found for app "gone".'], $response->getData());
	}

	public function testMissingManifestFileIsA404AndLogsDebug(): void {
		$this->logger->expects($this->once())
			->method('debug')
			->with('[ManifestController] manifest.json not readable at "' . $this->appDir . '/src/manifest.json"');

		$response = $this->controller->index('My_App-1');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Manifest not found for app "My_App-1".'], $response->getData());
	}

	public function testAppIdWithALineEndingIsA400(): void {
		$this->manifestService->expects($this->never())->method('getEnrichedManifest');

		$response = $this->controller->index("host\n");

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Invalid app ID.'], $response->getData());
	}

	public function testInvalidOrNonObjectJsonIsA404AndLogsAWarning(): void {
		$this->logger->expects($this->exactly(3))
			->method('warning')
			->with('[ManifestController] manifest.json for "host" is invalid JSON');
		$this->manifestService->expects($this->never())->method('getEnrichedManifest');

		foreach (['{broken', '42', ''] as $raw) {
			$this->writeManifest($raw);
			$response = $this->controller->index('host');
			$this->assertSame(404, $response->getStatus());
		}
	}

	public function testValidManifestIsEnrichedWithETagAndCacheHeader(): void {
		$this->writeManifest('{"version":"1.0.0","menu":[]}');
		$enriched = ['version' => '1.0.0', 'menu' => [], 'runtime' => ['user' => null]];
		$this->manifestService->expects($this->once())
			->method('getEnrichedManifest')
			->with(['version' => '1.0.0', 'menu' => []])
			->willReturn($enriched);

		$response = $this->controller->index('host');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($enriched, $response->getData());
		$this->assertSame(hash(algo: 'xxh128', data: '{"version":"1.0.0","menu":[],"runtime":{"user":null}}'), $response->getETag());
		$this->assertSame('private, no-cache', $response->getHeaders()['Cache-Control']);
	}

	/**
	 * Enrichment that throws answers a generic 500 and logs the detail only.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-enrichment-failure-does-not-leak-internals
	 *
	 * @return void
	 */
	public function testEnrichmentFailureIsA500AndLogsAnError(): void {
		$this->writeManifest('{"version":"1.0.0"}');
		$this->manifestService->method('getEnrichedManifest')->willThrowException(new RuntimeException('kaput'));
		$this->logger->expects($this->once())
			->method('error')
			->with('[ManifestController] Enrichment failed for app "host": kaput');

		$response = $this->controller->index('host');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error.'], $response->getData());
	}

	/**
	 * A traversal app id is refused with 400 before any app path is resolved.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-malformed-app-id-is-rejected-before-path-resolution
	 *
	 * @return void
	 */
	public function testATraversalAppIdIsA400BeforeAnyPathIsResolved(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->never())->method('getAppPath');
		$this->manifestService->expects($this->never())->method('getEnrichedManifest');
		$controller = ManifestControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->manifestService,
			$appManager,
			$this->logger
		);

		$response = $controller->index('../../etc');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Invalid app ID.'], $response->getData());
	}//end testATraversalAppIdIsA400BeforeAnyPathIsResolved()

	/**
	 * A re-request carrying the response's ETag in If-None-Match becomes a 304
	 * in Nextcloud's NotModifiedMiddleware, with the private no-cache header
	 * kept, while enrichment still ran for the request.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-warm-reload-revalidates-rather-than-re-transfers
	 *
	 * @return void
	 */
	public function testAWarmReloadWithTheETagIsA304(): void {
		$this->writeManifest('{"version":"1.0.0"}');
		$this->manifestService->expects($this->exactly(2))
			->method('getEnrichedManifest')
			->willReturn(['version' => '1.0.0', 'runtime' => ['user' => null]]);

		$first = $this->controller->index('host');
		$etag  = $first->getETag();
		$this->assertNotNull($etag);

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnMap([['IF_NONE_MATCH', '"' . $etag . '"'], ['IF_MODIFIED_SINCE', '']]);
		$again = (new NotModifiedMiddleware($request))->afterController($this->controller, 'index', $this->controller->index('host'));

		$this->assertSame(Http::STATUS_NOT_MODIFIED, $again->getStatus());
		$this->assertSame('private, no-cache', $again->getHeaders()['Cache-Control']);

		$stale = $this->createMock(IRequest::class);
		$stale->method('getHeader')->willReturnMap([['IF_NONE_MATCH', '"other"'], ['IF_MODIFIED_SINCE', '']]);
		$this->assertSame(200, (new NotModifiedMiddleware($stale))->afterController($this->controller, 'index', $first)->getStatus());
	}//end testAWarmReloadWithTheETagIsA304()
}
