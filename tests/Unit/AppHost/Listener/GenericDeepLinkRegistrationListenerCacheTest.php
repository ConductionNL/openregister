<?php

/**
 * AppHost GenericDeepLinkRegistrationListener — deep-link list cache tests.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Listener;

use OCA\OpenRegister\AppHost\Listener\GenericDeepLinkRegistrationListener;
use OCA\OpenRegister\Dto\DeepLinkRegistration;
use OCA\OpenRegister\Event\DeepLinkRegistrationEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkRegistryServiceInterface;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The registry asks for a leaf app's deep links on every page render; the
 * listener caches the manifest's deepLinks list keyed on the manifest's path,
 * mtime and size, so the whole manifest is decoded once per manifest version.
 *
 * @spec openspec/changes/apphost-boilerplate-controllers/tasks.md#task-2.5
 */
class GenericDeepLinkRegistrationListenerCacheTest extends TestCase {
	private string $appDir;

	/**
	 * In-memory cache contents, shared by every listener built in a test.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * Number of ICache::set calls.
	 */
	private int $writes = 0;

	protected function setUp(): void {
		$this->appDir = sys_get_temp_dir() . '/deeplink-cache-' . bin2hex(random_bytes(6));
		mkdir($this->appDir . '/src', 0777, true);
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		@unlink($this->appDir . '/src/manifest.json');
		@rmdir($this->appDir . '/src');
		@rmdir($this->appDir);
	}

	private function manifestPath(): string {
		return $this->appDir . '/src/manifest.json';
	}

	/**
	 * A manifest with one deep link per schema slug.
	 *
	 * @param array<int, string> $schemas Schema slugs.
	 */
	private function manifestFor(array $schemas): string {
		$links = [];
		foreach ($schemas as $schema) {
			$links[] = ['registerSlug' => 'petstore', 'schemaSlug' => $schema, 'urlTemplate' => '/apps/leafapp/#/' . $schema . '/{uuid}'];
		}

		return (string)json_encode(['deepLinks' => $links, 'pages' => [['id' => 'index']]]);
	}

	private function cacheFactory(): ICacheFactory {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->store[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl = 0): bool {
				$this->store[$key] = $value;
				$this->writes++;
				return true;
			}
		);

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->with('openregister_deeplinks')->willReturn($cache);
		return $factory;
	}

	private function listener(?LoggerInterface $logger = null): GenericDeepLinkRegistrationListener {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->with('leafapp')->willReturn($this->appDir);

		return new GenericDeepLinkRegistrationListener(
			'leafapp',
			$appManager,
			($logger ?? $this->createMock(LoggerInterface::class)),
			$this->cacheFactory()
		);
	}

	/**
	 * The schema slugs one event registers.
	 *
	 * @return array<int, string>
	 */
	private function registeredSchemas(GenericDeepLinkRegistrationListener $listener): array {
		$schemas = [];
		$registry = $this->createMock(DeepLinkRegistryServiceInterface::class);
		$registry->method('add')->willReturnCallback(
			function (DeepLinkRegistration $link) use (&$schemas): void {
				$schemas[] = $link->schemaSlug;
			}
		);

		$listener->handle(new DeepLinkRegistrationEvent($registry));
		return $schemas;
	}

	public function testASecondRequestRegistersFromTheCacheWithoutDecodingTheManifest(): void {
		file_put_contents($this->manifestPath(), $this->manifestFor(['pet', 'owner']));
		$mtime = (int)filemtime($this->manifestPath());

		$this->assertSame(['pet', 'owner'], $this->registeredSchemas($this->listener()));
		$this->assertSame(1, $this->writes);

		// Same size and mtime, unreadable as JSON: only a cache hit can still register both links.
		$raw = $this->manifestFor(['pet', 'owner']);
		file_put_contents($this->manifestPath(), str_repeat('x', strlen($raw)));
		touch($this->manifestPath(), $mtime);
		clearstatcache();

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame(['pet', 'owner'], $this->registeredSchemas($this->listener($logger)));
		$this->assertSame(1, $this->writes);
	}

	public function testAnUpdatedManifestIsReadAgain(): void {
		file_put_contents($this->manifestPath(), $this->manifestFor(['pet']));
		$this->assertSame(['pet'], $this->registeredSchemas($this->listener()));

		file_put_contents($this->manifestPath(), $this->manifestFor(['pet', 'owner', 'vet']));
		clearstatcache();

		$this->assertSame(['pet', 'owner', 'vet'], $this->registeredSchemas($this->listener()));
		$this->assertSame(2, $this->writes);
	}

	public function testAnInvalidManifestIsNotCachedAndWarnsEveryTime(): void {
		file_put_contents($this->manifestPath(), '{"deepLinks": [');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with($this->stringContains('manifest.json is invalid JSON'));

		$this->assertSame([], $this->registeredSchemas($this->listener($logger)));
		$this->assertSame([], $this->registeredSchemas($this->listener($logger)));
		$this->assertSame(0, $this->writes);
	}

	public function testAManifestWithoutDeepLinksCachesTheEmptyList(): void {
		file_put_contents($this->manifestPath(), '{"name": "leafapp"}');

		$this->assertSame([], $this->registeredSchemas($this->listener()));
		$this->assertSame([], $this->registeredSchemas($this->listener()));
		$this->assertSame(1, $this->writes);
		$this->assertSame([[]], array_values($this->store));
	}

	public function testAManifestThatCannotBeStatedIsReadWithoutTheCache(): void {
		file_put_contents($this->manifestPath(), $this->manifestFor(['pet']));
		FunctionShadow::override(
			'stat',
			fn (array $args, callable $real): mixed => $args[0] === $this->manifestPath() ? false : $real(...$args)
		);

		$this->assertSame(['pet'], $this->registeredSchemas($this->listener()));
		$this->assertSame(['pet'], $this->registeredSchemas($this->listener()));
		$this->assertSame(0, $this->writes);
		$this->assertSame([], $this->store);
	}

	public function testAManifestThatCannotBeReadRegistersNothingAndIsNotCached(): void {
		file_put_contents($this->manifestPath(), $this->manifestFor(['pet']));
		FunctionShadow::override(
			'file_get_contents',
			fn (array $args, callable $real): mixed => $args[0] === $this->manifestPath() ? false : $real(...$args)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame([], $this->registeredSchemas($this->listener($logger)));
		$this->assertSame(0, $this->writes);
	}

	public function testACacheFactoryThatFailsFallsBackToReadingTheManifest(): void {
		file_put_contents($this->manifestPath(), $this->manifestFor(['pet']));

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->willThrowException(new \RuntimeException('no memcache'));
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appDir);

		$listener = new GenericDeepLinkRegistrationListener('leafapp', $appManager, $this->createMock(LoggerInterface::class), $factory);

		$this->assertSame(['pet'], $this->registeredSchemas($listener));
	}
}
