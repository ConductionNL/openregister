<?php

/**
 * ScriptManifestLoader Unit Tests
 *
 * Locks down the manifest-resolution contract that drives webpack chunk
 * loading: the happy path (manifest present → ordered chunk names), and the
 * fallback branches (missing file, malformed JSON, unknown entry → null, which
 * makes the caller enqueue the legacy single script).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;

class ScriptManifestLoaderTest extends TestCase {
	/**
	 * Temporary directory acting as the build js/ output folder.
	 *
	 * @var string
	 */
	private string $jsDir;

	/**
	 * Create a unique temp directory for each test's manifest.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->jsDir = sys_get_temp_dir() . '/or-manifest-' . uniqid();
		mkdir($this->jsDir);
	}//end setUp()

	/**
	 * Remove the temp directory and its contents.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		foreach (['entrypoints', 'page-chunks'] as $name) {
			$manifest = $this->jsDir . '/openregister-' . $name . '.json';
			if (is_file($manifest) === true) {
				unlink($manifest);
			}
		}

		if (is_dir($this->jsDir) === true) {
			rmdir($this->jsDir);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Write a manifest file into the temp js/ directory.
	 *
	 * @param string $contents Raw file contents to write.
	 *
	 * @return void
	 */
	private function writeManifest(string $contents): void {
		file_put_contents($this->jsDir . '/openregister-entrypoints.json', $contents);
	}//end writeManifest()

	/**
	 * Happy path: a present manifest yields the entry's chunks in order with
	 * the '.js' extension stripped (so they are ready for Util::addScript).
	 *
	 * @return void
	 */
	public function testResolvesOrderedChunksFromManifest(): void {
		$this->writeManifest(
			json_encode(
				[
					'main' => [
						'openregister-openregister-vendor.js',
						'openregister-shared.js',
						'openregister-main.js',
					],
				]
			)
		);

		$result = ScriptManifestLoader::resolveEntryScripts(
			appId: 'openregister',
			entry: 'main',
			jsDirectory: $this->jsDir
		);

		$this->assertSame(
			[
				'openregister-openregister-vendor',
				'openregister-shared',
				'openregister-main',
			],
			$result
		);
	}//end testResolvesOrderedChunksFromManifest()

	/**
	 * Missing manifest: resolution returns null so the caller falls back to the
	 * legacy single script.
	 *
	 * @return void
	 */
	public function testReturnsNullWhenManifestMissing(): void {
		// No manifest written into the temp directory.
		$result = ScriptManifestLoader::resolveEntryScripts(
			appId: 'openregister',
			entry: 'main',
			jsDirectory: $this->jsDir
		);

		$this->assertNull($result);
	}//end testReturnsNullWhenManifestMissing()

	/**
	 * Malformed manifest: invalid JSON decodes to a non-array, so resolution
	 * returns null rather than throwing.
	 *
	 * @return void
	 */
	public function testReturnsNullWhenManifestMalformed(): void {
		$this->writeManifest('this is not valid json');

		$result = ScriptManifestLoader::resolveEntryScripts(
			appId: 'openregister',
			entry: 'main',
			jsDirectory: $this->jsDir
		);

		$this->assertNull($result);
	}//end testReturnsNullWhenManifestMalformed()

	/**
	 * Unreadable manifest: a manifest file that exists but cannot be read resolves to null.
	 *
	 * @return void
	 */
	public function testReturnsNullWhenManifestUnreadable(): void {
		$this->writeManifest('{"main": ["openregister-main.js"]}');
		$manifest = $this->jsDir . '/openregister-entrypoints.json';
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): string|false => ($args[0] === $manifest) ? false : $real(...$args)
		);

		$result = ScriptManifestLoader::resolveEntryScripts(
			appId: 'openregister',
			entry: 'main',
			jsDirectory: $this->jsDir
		);

		$this->assertNull($result);
	}//end testReturnsNullWhenManifestUnreadable()

	/**
	 * Unknown entry: a valid manifest that does not list the requested entry
	 * resolves to null.
	 *
	 * @return void
	 */
	public function testReturnsNullWhenEntryNotInManifest(): void {
		$this->writeManifest(json_encode(['main' => ['openregister-main.js']]));

		$result = ScriptManifestLoader::resolveEntryScripts(
			appId: 'openregister',
			entry: 'doesNotExist',
			jsDirectory: $this->jsDir
		);

		$this->assertNull($result);
	}//end testReturnsNullWhenEntryNotInManifest()

	/**
	 * Write a page chunks manifest into the temp js/ directory.
	 *
	 * @param array<string, mixed> $routes Route -> files.
	 *
	 * @return void
	 */
	private function writePageChunks(array $routes): void {
		file_put_contents($this->jsDir . '/openregister-page-chunks.json', json_encode($routes));
	}//end writePageChunks()

	/**
	 * A request path resolves to the chunks of its route, '.js' stripped; a
	 * ':param' segment matches one path segment, also behind '/index.php'.
	 *
	 * @return void
	 */
	public function testResolvesThePageChunksOfTheRequestRoute(): void {
		$this->writePageChunks(
			[
				'/'            => ['openregister-dashboard.js'],
				'/schemas'     => ['openregister-schemas.js', 'openregister-vendors-index.js'],
				'/schemas/:id' => ['openregister-schema-detail.js'],
			]
		);

		$this->assertSame(
			['openregister-schemas', 'openregister-vendors-index'],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/openregister/schemas', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			['openregister-schema-detail'],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/index.php/apps/openregister/schemas/12/', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			['openregister-dashboard'],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/openregister', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			[],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/openregister/schemas/12/extra', jsDirectory: $this->jsDir)
		);
	}//end testResolvesThePageChunksOfTheRequestRoute()

	/**
	 * Without a manifest, outside the app, or with a file name that is not a
	 * plain script name, nothing is added.
	 *
	 * @return void
	 */
	public function testResolvesNoPageChunksWhenNothingSafeMatches(): void {
		$this->assertSame(
			[],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/openregister/schemas', jsDirectory: $this->jsDir)
		);

		$this->writePageChunks(['/schemas' => ['../evil.js', 'openregister-ok.js', 42], '/x' => 'not-a-list']);

		$this->assertSame(
			[],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/files/schemas', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			['openregister-ok'],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/openregister/schemas', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			[],
			ScriptManifestLoader::resolvePageScripts(appId: 'openregister', pathInfo: '/apps/openregister/x', jsDirectory: $this->jsDir)
		);
	}//end testResolvesNoPageChunksWhenNothingSafeMatches()

	/**
	 * An entry's extracted component sheets are listed beside its scripts:
	 * scripts resolve to the .js files only, styles to the .css files only,
	 * both in manifest order and without their extension.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function testSeparatesAnEntrysScriptsAndSheets(): void {
		$this->writeManifest(
			json_encode(
				[
					'main' => [
						'openregister-vendor-a.js',
						'openregister-vendor-a.css',
						'openregister-main.js',
						'openregister-main.css',
					],
					'filesSidebar' => ['openregister-filesSidebar.js'],
				]
			)
		);

		$this->assertSame(
			['openregister-vendor-a', 'openregister-main'],
			ScriptManifestLoader::resolveEntryScripts(appId: 'openregister', entry: 'main', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			['openregister-vendor-a', 'openregister-main'],
			ScriptManifestLoader::resolveEntryStyles(appId: 'openregister', entry: 'main', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			[],
			ScriptManifestLoader::resolveEntryStyles(appId: 'openregister', entry: 'filesSidebar', jsDirectory: $this->jsDir)
		);
		$this->assertSame(
			[],
			ScriptManifestLoader::resolveEntryStyles(appId: 'openregister', entry: 'unknown', jsDirectory: $this->jsDir)
		);
	}//end testSeparatesAnEntrysScriptsAndSheets()

	/**
	 * No manifest, or a sheet name that is not a plain chunk filename: no sheet is linked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function testLinksNoSheetWhenNothingSafeIsListed(): void {
		$this->assertSame(
			[],
			ScriptManifestLoader::resolveEntryStyles(appId: 'openregister', entry: 'main', jsDirectory: $this->jsDir)
		);

		$this->writeManifest(json_encode(['main' => ['../evil.css', 'openregister-ok.css', 42, 'openregister-main.js']]));

		$this->assertSame(
			['openregister-ok'],
			ScriptManifestLoader::resolveEntryStyles(appId: 'openregister', entry: 'main', jsDirectory: $this->jsDir)
		);
	}//end testLinksNoSheetWhenNothingSafeIsListed()

	/**
	 * The in-app route of a request path, and a route as its pattern.
	 *
	 * @return void
	 */
	public function testAppRouteAndRoutePattern(): void {
		$this->assertSame('/', ScriptManifestLoader::appRoute(appId: 'openregister', pathInfo: '/apps/openregister/'));
		$this->assertSame('/registers/5/api', ScriptManifestLoader::appRoute(appId: 'openregister', pathInfo: '/index.php/apps/openregister/registers/5/api'));
		$this->assertNull(ScriptManifestLoader::appRoute(appId: 'openregister', pathInfo: '/apps/openregisterx/schemas'));
		$this->assertNull(ScriptManifestLoader::appRoute(appId: 'openregister', pathInfo: '/apps/files/'));

		$this->assertSame('#^/objects/[^/]+/[^/]+$#', ScriptManifestLoader::routePattern(route: '/objects/:register/:schema'));
		$this->assertSame('#^/a\\.b$#', ScriptManifestLoader::routePattern(route: '/a.b'));
	}//end testAppRouteAndRoutePattern()

}//end class
