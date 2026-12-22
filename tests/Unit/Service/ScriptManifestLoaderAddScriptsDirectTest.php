<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\EntryScripts;
use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCP\Util;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The page-facing halves of ScriptManifestLoader, called directly: addEntryScripts,
 * addPageScripts and the EntryScripts::add wrapper queue the resolved chunks on
 * OCP\Util's script list (the resolve* halves have their own test).
 *
 * The manifests are seeded into the loader's cache under the path its default js/
 * folder resolves to, for an app id no real bundle uses; Util's and the cache's
 * state are put back after every test.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */
class ScriptManifestLoaderAddScriptsDirectTest extends TestCase {

	private const APP = 'orprobescripts';

	private ReflectionProperty $scripts;

	private ReflectionProperty $cache;

	/** @var array<string, mixed> */
	private array $scriptsBefore = [];

	/** @var array<string, mixed> */
	private array $cacheBefore = [];

	protected function setUp(): void {
		$this->scripts       = new ReflectionProperty(Util::class, 'scripts');
		$this->cache         = new ReflectionProperty(ScriptManifestLoader::class, 'manifestCache');
		$this->scriptsBefore = $this->scripts->getValue();
		$this->cacheBefore   = $this->cache->getValue();
	}//end setUp()

	protected function tearDown(): void {
		$this->scripts->setValue(null, $this->scriptsBefore);
		$this->cache->setValue(null, $this->cacheBefore);
	}//end tearDown()

	/**
	 * Seed a manifest where the loader looks for it by default.
	 *
	 * @param string               $name     'entrypoints' or 'page-chunks'.
	 * @param array<string, mixed> $manifest The decoded manifest.
	 */
	private function seed(string $name, array $manifest): void {
		$directory = dirname((string) (new ReflectionClass(ScriptManifestLoader::class))->getFileName()).'/../../js';
		$cache     = $this->cache->getValue();
		$cache[$directory.'/'.self::APP.'-'.$name.'.json'] = $manifest;
		$this->cache->setValue(null, $cache);
	}//end seed()

	/**
	 * The bundle scripts queued for the probe app (translations Util adds left out).
	 *
	 * @return string[]
	 */
	private function queued(): array {
		$scripts = ($this->scripts->getValue()[self::APP] ?? []);
		return array_values(array_filter($scripts, static fn (string $path): bool => str_starts_with($path, self::APP.'/js/')));
	}//end queued()

	public function testAddEntryScriptsQueuesTheEntrysChunksInManifestOrder(): void {
		$this->seed('entrypoints', ['main' => ['vendors-a.js', 'orprobescripts-main.js'], 'other' => ['x.js']]);

		(new ScriptManifestLoader())->addEntryScripts(appId: self::APP, entry: 'main', fallbackScript: 'legacy');

		$this->assertSame([self::APP.'/js/vendors-a', self::APP.'/js/orprobescripts-main'], $this->queued());
	}//end testAddEntryScriptsQueuesTheEntrysChunksInManifestOrder()

	public function testAddEntryScriptsFallsBackWhenTheManifestDoesNotListTheEntry(): void {
		$this->seed('entrypoints', ['other' => ['x.js']]);

		(new ScriptManifestLoader())->addEntryScripts(appId: self::APP, entry: 'main', fallbackScript: 'legacy');

		$this->assertSame([self::APP.'/js/legacy'], $this->queued());
	}//end testAddEntryScriptsFallsBackWhenTheManifestDoesNotListTheEntry()

	public function testEntryScriptsAddDelegatesToTheLoader(): void {
		$this->seed('entrypoints', ['dash' => ['d1.js', 'd2.js']]);

		(new EntryScripts())->add(appId: self::APP, entry: 'dash', fallbackScript: 'legacy');
		(new EntryScripts())->add(appId: self::APP, entry: 'missing', fallbackScript: 'legacy');

		$this->assertSame([self::APP.'/js/d1', self::APP.'/js/d2', self::APP.'/js/legacy'], $this->queued());
	}//end testEntryScriptsAddDelegatesToTheLoader()

	public function testAddPageScriptsQueuesTheChunksOfTheMatchingRoute(): void {
		$this->seed('page-chunks', ['/registers' => ['list.js'], '/registers/:id' => ['detail.js', 'bad name.js', 7, 'detail-extra.js']]);

		(new ScriptManifestLoader())->addPageScripts(appId: self::APP, pathInfo: '/index.php/apps/'.self::APP.'/registers/12');

		$this->assertSame([self::APP.'/js/detail', self::APP.'/js/detail-extra'], $this->queued());
	}//end testAddPageScriptsQueuesTheChunksOfTheMatchingRoute()

	public function testAddPageScriptsQueuesNothingWithoutAMatchingRoute(): void {
		$this->seed('page-chunks', ['/registers' => ['list.js']]);

		(new ScriptManifestLoader())->addPageScripts(appId: self::APP, pathInfo: '/index.php/apps/'.self::APP.'/schemas');
		(new ScriptManifestLoader())->addPageScripts(appId: self::APP, pathInfo: '/index.php/apps/files/registers');

		$this->assertSame([], $this->queued());
	}//end testAddPageScriptsQueuesNothingWithoutAMatchingRoute()
}//end class
