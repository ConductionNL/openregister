<?php

/**
 * Unit tests for AppPickerCatalog.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerCatalog;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins which enabled apps ask for a Smart Picker entry, and the name and icon it is listed under.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
#[CoversClass(AppPickerCatalog::class)]
final class AppPickerCatalogTest extends TestCase {

	/**
	 * The temporary root holding one directory per app.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * How often a manifest was compiled, counted through the cache writes.
	 *
	 * @var int
	 */
	private int $compiled = 0;

	/**
	 * What the fake cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * Write the manifests of pipelinq (asks for an entry), larpinq (does not) and openregister (has the generic one).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir().'/or-app-picker-'.uniqid();
		$lead       = ['registerSlug' => 'pipelinq', 'schemaSlug' => 'lead', 'urlTemplate' => '/apps/pipelinq/leads/{uuid}'];
		$this->manifest(appId: 'pipelinq', manifest: ['deepLinks' => [$lead], 'references' => ['picker' => ['schemas' => ['lead']]]]);
		$character = ['registerSlug' => 'larpinq', 'schemaSlug' => 'character', 'urlTemplate' => '/apps/larpinq/characters/{uuid}'];
		$this->manifest(appId: 'larpinq', manifest: ['deepLinks' => [$character]]);
		$object = ['registerSlug' => 'openregister', 'schemaSlug' => 'thing', 'urlTemplate' => '/apps/openregister/things/{uuid}'];
		$this->manifest(appId: 'openregister', manifest: ['deepLinks' => [$object], 'references' => ['picker' => true]]);
	}//end setUp()

	/**
	 * Remove the temporary app directories.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (['pipelinq', 'larpinq', 'openregister'] as $appId) {
			@unlink($this->root.'/'.$appId.'/src/manifest.json');
			@rmdir($this->root.'/'.$appId.'/src');
			@rmdir($this->root.'/'.$appId);
		}

		@rmdir($this->root);
	}//end tearDown()

	/**
	 * Write one app's manifest.
	 *
	 * @param string               $appId    The app.
	 * @param array<string, mixed> $manifest The manifest.
	 *
	 * @return void
	 */
	private function manifest(string $appId, array $manifest): void {
		mkdir($this->root.'/'.$appId.'/src', 0777, true);
		file_put_contents($this->root.'/'.$appId.'/src/manifest.json', json_encode($manifest));
	}//end manifest()

	/**
	 * The catalog over an app manager that knows the three apps, and a recording cache.
	 *
	 * @param array<string, string|null> $icons The icon per app; a missing app has none.
	 *
	 * @return AppPickerCatalog
	 */
	private function catalog(array $icons=[]): AppPickerCatalog {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('getEnabledApps')->willReturnCallback(fn (): array => [...array_values(array_diff(scandir($this->root), ['.', '..'])), 'deck']);
		$apps->method('isEnabledForAnyone')->willReturn(true);
		$apps->method('getAppPath')->willReturnCallback(fn (string $app): string => $this->root.'/'.$app);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$apps->method('getAppInfo')->willReturnCallback(static fn (string $app): ?array => ['pipelinq' => ['name' => 'Pipelinq']][$app] ?? null);
		$apps->method('getAppIcon')->willReturnCallback(static fn (string $app): ?string => $icons[$app] ?? null);

		$cache = $this->createStub(type: ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->stored[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->compiled++;
				$this->stored[$key] = $value;
				return true;
			}
		);
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class));
		return new AppPickerCatalog(indexes: $indexes, appManager: $apps, cacheFactory: $factory);
	}//end catalog()

	/**
	 * Only the app that declares the block is listed; OpenRegister and apps without a manifest are not.
	 *
	 * @return void
	 */
	public function testOnlyDeclaringAppsAreListed(): void {
		$declarations = $this->catalog()->declarations();

		$this->assertSame(['pipelinq'], array_keys($declarations));
		$this->assertSame([['register' => 'pipelinq', 'schema' => 'lead']], $declarations['pipelinq']->targets);
	}//end testOnlyDeclaringAppsAreListed()

	/**
	 * No entry without the declaration: larpinq and OpenRegister itself have no declaration.
	 *
	 * @return void
	 */
	public function testNoEntryWithoutTheDeclaration(): void {
		$catalog = $this->catalog();

		$this->assertNull($catalog->declaration(appId: 'larpinq'));
		$this->assertNull($catalog->declaration(appId: 'openregister'));
		$this->assertNotNull($catalog->declaration(appId: 'pipelinq'));
	}//end testNoEntryWithoutTheDeclaration()

	/**
	 * The catalog gives each app's name and icon for its entry.
	 *
	 * @return void
	 */
	public function testNameAndIcon(): void {
		$catalog = $this->catalog(icons: ['pipelinq' => '/apps/pipelinq/img/app.svg']);

		$this->assertSame('Pipelinq', $catalog->appName(appId: 'pipelinq'));
		$this->assertSame('/apps/pipelinq/img/app.svg', $catalog->appIcon(appId: 'pipelinq'));
		$this->assertSame('', $catalog->appIcon(appId: 'larpinq'));
	}//end testNameAndIcon()

	/**
	 * A container that gives the app manager, cache and logger gives a catalog; one that cannot gives none.
	 *
	 * @return void
	 */
	public function testFromContainer(): void {
		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				IAppManager::class => $this->createStub(type: IAppManager::class),
				ICacheFactory::class => $this->createStub(type: ICacheFactory::class),
				LoggerInterface::class => $this->createStub(type: LoggerInterface::class),
			}
		);
		$this->assertInstanceOf(AppPickerCatalog::class, AppPickerCatalog::fromContainer(container: $container));

		$empty = $this->createStub(type: ContainerInterface::class);
		$empty->method('get')->willThrowException(new RuntimeException('nothing here'));
		$this->assertNull(AppPickerCatalog::fromContainer(container: $empty));
	}//end testFromContainer()

	/**
	 * When the enabled apps cannot be listed, there are no declarations and one warning, never an exception.
	 *
	 * @return void
	 */
	public function testAFailureGivesNoDeclarations(): void {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('getEnabledApps')->willThrowException(new RuntimeException('no apps'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $this->createStub(type: ICacheFactory::class), logger: $logger);

		$this->assertSame([], (new AppPickerCatalog(indexes: $indexes, appManager: $apps, logger: $logger))->declarations());
	}//end testAFailureGivesNoDeclarations()

	/**
	 * An app without a name in its info.xml is listed under its id.
	 *
	 * @return void
	 */
	public function testAnAppWithoutANameUsesItsId(): void {
		$this->manifest(appId: 'nameless', manifest: ['deepLinks' => [['registerSlug' => 'n', 'schemaSlug' => 's', 'urlTemplate' => '/apps/nameless/s/{uuid}']], 'references' => ['picker' => true]]);

		try {
			$catalog = $this->catalog();
			$this->assertNotNull($catalog->declaration(appId: 'nameless'));
			$this->assertSame('nameless', $catalog->appName(appId: 'nameless'));
		} finally {
			@unlink($this->root.'/nameless/src/manifest.json');
			@rmdir($this->root.'/nameless/src');
			@rmdir($this->root.'/nameless');
		}
	}//end testAnAppWithoutANameUsesItsId()

	/**
	 * Each declaring or plain app manifest is compiled once (OpenRegister's own is never read); later reads come from memory and cache.
	 *
	 * @return void
	 */
	public function testManifestsAreReadOnce(): void {
		$catalog = $this->catalog();
		$catalog->declarations();
		$catalog->declaration(appId: 'pipelinq');
		$this->assertSame(3, $this->compiled, 'Two compiled indexes and the list itself.');

		$this->catalog()->declarations();
		$this->assertSame(3, $this->compiled);
	}//end testManifestsAreReadOnce()

	/**
	 * A warm request takes the list from the cache without touching a manifest; a version change rebuilds it.
	 *
	 * @return void
	 */
	public function testAWarmRequestReadsNoManifest(): void {
		$this->catalog()->declarations();
		rename($this->root.'/pipelinq/src/manifest.json', $this->root.'/pipelinq/src/manifest.gone');

		try {
			$this->assertSame(['pipelinq'], array_keys($this->catalog()->declarations()));
		} finally {
			rename($this->root.'/pipelinq/src/manifest.gone', $this->root.'/pipelinq/src/manifest.json');
		}
	}//end testAWarmRequestReadsNoManifest()
}//end class
