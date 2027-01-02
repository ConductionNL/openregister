<?php

/**
 * Tests for AppRouteIndexes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins how the index of the app a link points into is found, compiled once and cached.
 */
#[CoversClass(AppRouteIndexes::class)]
final class AppRouteIndexesTest extends TestCase {

	private const UUID = '0b6f2c1e-3c2d-4a8f-9d2e-1f3a4b5c6d7e';

	/**
	 * A temporary app directory holding src/manifest.json.
	 *
	 * @var string
	 */
	private string $appPath = '';

	/**
	 * What the fake cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * Write a dossiq-like manifest into a temporary app directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir().'/or-app-routes-'.uniqid();
		mkdir($this->appPath.'/src', 0777, true);
		$manifest = ['deepLinks' => [['registerSlug' => 'dossiq', 'schemaSlug' => 'case', 'urlTemplate' => '/apps/dossiq/cases/{uuid}']]];
		file_put_contents($this->appPath.'/src/manifest.json', json_encode($manifest));
	}//end setUp()

	/**
	 * Remove the temporary app directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		@unlink($this->appPath.'/src/manifest.json');
		@rmdir($this->appPath.'/src');
		@rmdir($this->appPath);
	}//end tearDown()

	/**
	 * The loader over an app manager that knows dossiq (enabled or not) and a recording cache.
	 *
	 * @param bool $enabled Whether dossiq is enabled.
	 *
	 * @return AppRouteIndexes
	 */
	private function indexes(bool $enabled=true): AppRouteIndexes {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $enabled === true && $app === 'dossiq');
		$apps->method('getAppPath')->willReturn($this->appPath);
		$apps->method('getAppVersion')->willReturn('1.2.3');

		$cache = $this->createStub(type: ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->stored[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		return new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class));
	}//end indexes()

	/**
	 * A link into an enabled app resolves through its manifest, and the compiled index is cached by version.
	 *
	 * @return void
	 */
	public function testALinkIntoAnEnabledAppUsesItsManifestAndCachesIt(): void {
		$index = $this->indexes()->forPath(path: '/apps/dossiq/cases/'.self::UUID);

		self::assertNotNull(actual: $index);
		self::assertSame(expected: self::UUID, actual: $index->match('/apps/dossiq/cases/'.self::UUID)?->identifier);
		self::assertCount(expectedCount: 1, haystack: $this->stored);
		self::assertStringStartsWith(prefix: 'v2-dossiq-1.2.3-', string: (string)array_key_first($this->stored));
	}//end testALinkIntoAnEnabledAppUsesItsManifestAndCachesIt()

	/**
	 * An index cached by an older release, without the format version in its key, is not read: the manifest is compiled again.
	 *
	 * @return void
	 */
	public function testAnIndexCachedByAnOlderReleaseIsCompiledAgain(): void {
		$indexes = $this->indexes();
		$indexes->forPath(path: '/apps/dossiq/cases/'.self::UUID);
		$key = (string)array_key_first($this->stored);

		$this->stored = [substr($key, strlen('v2-')) => ['appId' => 'dossiq', 'routes' => []]];

		self::assertSame(expected: self::UUID, actual: $this->indexes()->forPath(path: '/apps/dossiq/cases/'.self::UUID)?->match('/apps/dossiq/cases/'.self::UUID)?->identifier);
	}//end testAnIndexCachedByAnOlderReleaseIsCompiledAgain()

	/**
	 * A cached index is used without reading the manifest again.
	 *
	 * @return void
	 */
	public function testACachedIndexIsReused(): void {
		$indexes = $this->indexes();
		$indexes->forPath(path: '/apps/dossiq/cases/'.self::UUID);
		$key = (string)array_key_first($this->stored);
		$this->stored[$key]['routes'] = [];

		self::assertNull(actual: $indexes->forPath(path: '/apps/dossiq/cases/'.self::UUID)?->match('/apps/dossiq/cases/'.self::UUID));
	}//end testACachedIndexIsReused()

	/**
	 * A disabled app, a link outside /apps and an app without a manifest give no index.
	 *
	 * @return void
	 */
	public function testNoIndexWithoutAnEnabledAppAndAManifest(): void {
		self::assertNull(actual: $this->indexes(enabled: false)->forPath(path: '/apps/dossiq/cases/'.self::UUID));
		self::assertNull(actual: $this->indexes()->forPath(path: '/settings/user'));

		unlink($this->appPath.'/src/manifest.json');
		self::assertNull(actual: $this->indexes()->forPath(path: '/apps/dossiq/cases/'.self::UUID));
	}//end testNoIndexWithoutAnEnabledAppAndAManifest()

	/**
	 * A changed manifest builds a new index instead of serving the cached one.
	 *
	 * @return void
	 */
	public function testAChangedManifestBuildsANewIndex(): void {
		$indexes = $this->indexes();
		$indexes->forPath(path: '/apps/dossiq/cases/'.self::UUID);

		$manifest = ['deepLinks' => [['registerSlug' => 'dossiq', 'schemaSlug' => 'case', 'urlTemplate' => '/apps/dossiq/dossiers/{uuid}']]];
		file_put_contents($this->appPath.'/src/manifest.json', json_encode($manifest));
		touch($this->appPath.'/src/manifest.json', time() + 60);

		$index = $indexes->forPath(path: '/apps/dossiq/dossiers/'.self::UUID);

		self::assertSame(expected: self::UUID, actual: $index?->match('/apps/dossiq/dossiers/'.self::UUID)?->identifier);
		self::assertCount(expectedCount: 2, haystack: $this->stored);
	}//end testAChangedManifestBuildsANewIndex()
}//end class
