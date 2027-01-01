<?php

/**
 * Behaviour tests for RegisterDocumentLoader against a real temporary app directory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoader;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * Missing app, malformed base, malformed fragment and list merging.
 */
class RegisterDocumentLoaderBehaviourTest extends TestCase {

	private string $root;

	/**
	 * Create an empty app directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->root = (string)tempnam(sys_get_temp_dir(), 'rdl');
		unlink($this->root);
		mkdir($this->root . '/lib/Settings/register.d', 0777, true);
	}//end setUp()

	/**
	 * Remove the app directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		$this->rmTree($this->root);
		parent::tearDown();
	}//end tearDown()

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir The directory.
	 *
	 * @return void
	 */
	private function rmTree(string $dir): void {
		foreach (glob($dir . '/{,.}[!.,!..]*', GLOB_BRACE) ?: [] as $entry) {
			if (is_dir($entry) === true) {
				$this->rmTree($entry);
				continue;
			}

			unlink($entry);
		}

		rmdir($dir);
	}//end rmTree()

	/**
	 * A loader whose app manager points at the temp directory.
	 *
	 * @return RegisterDocumentLoader
	 */
	private function loader(): RegisterDocumentLoader {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->with('demo')->willReturn($this->root);
		return new RegisterDocumentLoader($appManager);
	}//end loader()

	/**
	 * An app the manager cannot locate yields no document and no version.
	 *
	 * @return void
	 */
	public function testAnUnknownAppYieldsNoDocument(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->once())
			->method('getAppPath')
			->with('ghost')
			->willThrowException(new AppPathNotFoundException('ghost'));

		$this->assertSame([null, ''], (new RegisterDocumentLoader($appManager))->load('ghost'));
	}//end testAnUnknownAppYieldsNoDocument()

	/**
	 * A base document that is not JSON yields no document.
	 *
	 * @return void
	 */
	public function testAMalformedBaseDocumentYieldsNoDocument(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', '{not json');

		$this->assertSame([null, ''], $this->loader()->load('demo'));
	}//end testAMalformedBaseDocumentYieldsNoDocument()

	/**
	 * A base document that is valid JSON but a scalar yields no document.
	 *
	 * @return void
	 */
	public function testAScalarBaseDocumentYieldsNoDocument(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', '"just a string"');

		$this->assertSame([null, ''], $this->loader()->load('demo'));
	}//end testAScalarBaseDocumentYieldsNoDocument()

	/**
	 * A malformed fragment is skipped, the good one still merges, the result is
	 * flagged incomplete, and only the merged fragment enters the version.
	 *
	 * @return void
	 */
	public function testAMalformedFragmentIsSkippedAndFlagsIncomplete(): void {
		file_put_contents(
			$this->root . '/lib/Settings/demo_register.json',
			json_encode(['info' => ['version' => '1.2.0'], 'tags' => ['a']])
		);
		$good = json_encode(['tags' => ['b'], 'extra' => true]);
		file_put_contents($this->root . '/lib/Settings/register.d/10-good.json', $good);
		file_put_contents($this->root . '/lib/Settings/register.d/20-bad.json', '{broken');

		[$data, $version, $complete] = $this->loader()->load('demo');

		$this->assertSame(['info' => ['version' => '1.2.0'], 'tags' => ['a', 'b'], 'extra' => true], $data);
		$this->assertSame('1.2.0+frag.' . substr(md5('10-good.json:' . md5($good) . ';'), 0, 8), $version);
		$this->assertFalse($complete);
	}//end testAMalformedFragmentIsSkippedAndFlagsIncomplete()

	/**
	 * A base document that exists but cannot be read yields no document.
	 *
	 * @return void
	 */
	public function testAnUnreadableBaseDocumentYieldsNoDocument(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['info' => ['version' => '1.2.0']]));
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): mixed => str_ends_with((string)$args[0], '/demo_register.json') ? false : $real(...$args)
		);

		$this->assertSame([null, ''], $this->loader()->load('demo'));
	}//end testAnUnreadableBaseDocumentYieldsNoDocument()

	/**
	 * A fragment folder that cannot be listed leaves the base unmerged, unversioned
	 * by fragments, and flagged incomplete.
	 *
	 * @return void
	 */
	public function testAnUnlistableFragmentFolderIsIncomplete(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['info' => ['version' => '1.2.0']]));
		file_put_contents($this->root . '/lib/Settings/register.d/10-good.json', json_encode(['x' => 1]));
		FunctionShadow::override('glob', static fn (array $args, callable $real): mixed => false);

		$this->assertSame([['info' => ['version' => '1.2.0']], '1.2.0', false], $this->loader()->load('demo'));
	}//end testAnUnlistableFragmentFolderIsIncomplete()

	/**
	 * An unreadable fragment is skipped, the readable one still merges, and the
	 * result is flagged incomplete.
	 *
	 * @return void
	 */
	public function testAnUnreadableFragmentIsSkippedAndFlagsIncomplete(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['info' => ['version' => '1.2.0']]));
		$good = json_encode(['x' => 1]);
		file_put_contents($this->root . '/lib/Settings/register.d/10-good.json', $good);
		file_put_contents($this->root . '/lib/Settings/register.d/20-locked.json', json_encode(['y' => 2]));
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): mixed => str_ends_with((string)$args[0], '/20-locked.json') ? false : $real(...$args)
		);

		[$data, $version, $complete] = $this->loader()->load('demo');

		$this->assertSame(['info' => ['version' => '1.2.0'], 'x' => 1], $data);
		$this->assertSame('1.2.0+frag.' . substr(md5('10-good.json:' . md5($good) . ';'), 0, 8), $version);
		$this->assertFalse($complete);
	}//end testAnUnreadableFragmentIsSkippedAndFlagsIncomplete()

	/**
	 * Paired control: with only good fragments the result is complete.
	 *
	 * @return void
	 */
	public function testOnlyGoodFragmentsAreComplete(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['info' => ['version' => '1.2.0']]));
		file_put_contents($this->root . '/lib/Settings/register.d/10-good.json', json_encode(['x' => 1]));

		[$data, , $complete] = $this->loader()->load('demo');

		$this->assertSame(['info' => ['version' => '1.2.0'], 'x' => 1], $data);
		$this->assertTrue($complete);
	}//end testOnlyGoodFragmentsAreComplete()

	/**
	 * Lists concatenate, maps merge key-by-key, and a map over a list recurses.
	 *
	 * @return void
	 */
	public function testDeepMergeConcatenatesListsAndMergesMaps(): void {
		$merged = RegisterDocumentLoader::deepMergeConfig(
			['list' => [1, 2], 'empty' => [], 'map' => ['a' => 1, 'b' => ['x' => 1]], 'mixed' => [1]],
			['list' => [3], 'empty' => [9], 'map' => ['b' => ['y' => 2]], 'mixed' => ['k' => 'v']]
		);

		$this->assertSame(
			[
				'list' => [1, 2, 3],
				'empty' => [9],
				'map' => ['a' => 1, 'b' => ['x' => 1, 'y' => 2]],
				'mixed' => [0 => 1, 'k' => 'v'],
			],
			$merged
		);
	}//end testDeepMergeConcatenatesListsAndMergesMaps()

	/**
	 * Without fragments the version is the base document's own, defaulting to 0.0.0.
	 *
	 * @return void
	 */
	public function testWithoutFragmentsTheVersionIsTheDocumentsOwn(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['info' => ['version' => '1.2.0']]));
		$this->assertSame([['info' => ['version' => '1.2.0']], '1.2.0', true], $this->loader()->load('demo'));

		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['x' => 1]));
		$this->assertSame([['x' => 1], '0.0.0', true], $this->loader()->load('demo'));
	}//end testWithoutFragmentsTheVersionIsTheDocumentsOwn()

	/**
	 * A fragment folds the hash of its name and content into the version, so editing it changes the version.
	 *
	 * @return void
	 */
	public function testAFragmentFoldsItsSignatureIntoTheVersion(): void {
		file_put_contents($this->root . '/lib/Settings/demo_register.json', json_encode(['info' => ['version' => '1.2.0']]));
		$fragment = json_encode(['x' => 1]);
		file_put_contents($this->root . '/lib/Settings/register.d/10-good.json', $fragment);

		[, $version] = $this->loader()->load('demo');

		$this->assertSame('1.2.0+frag.' . substr(md5('10-good.json:' . md5((string)$fragment) . ';'), 0, 8), $version);
	}//end testAFragmentFoldsItsSignatureIntoTheVersion()

	/**
	 * A missing base document yields no document; a missing fragment folder is complete.
	 *
	 * @return void
	 */
	public function testAMissingBaseDocumentYieldsNoDocument(): void {
		$this->assertSame([null, ''], $this->loader()->load('demo'));
	}//end testAMissingBaseDocumentYieldsNoDocument()

	/**
	 * A scalar overlay replaces an array, an array replaces a null or scalar, and a new key is added.
	 *
	 * @return void
	 */
	public function testDeepMergeLetsTheOverlayWinOverNonArrays(): void {
		$merged = RegisterDocumentLoader::deepMergeConfig(
			['arr' => [1], 'nil' => null, 'num' => 3],
			['arr' => 'x', 'nil' => ['a' => 1], 'num' => [2], 'new' => true]
		);

		$this->assertSame(['arr' => 'x', 'nil' => ['a' => 1], 'num' => [2], 'new' => true], $merged);
	}//end testDeepMergeLetsTheOverlayWinOverNonArrays()
	/**
	 * The import carries the app, the document, its version and the force flag from the loaded pair.
	 *
	 * @return void
	 */
	public function testTheImportTakesTheDocumentAndVersionFromTheLoadedPair(): void {
		$import = RegisterDocumentLoader::importOf(appId: 'demo', document: [['info' => ['version' => '1.2.0']], '1.2.0+frag.abc', true], force: true);

		$this->assertSame('demo', $import->appId);
		$this->assertSame(['info' => ['version' => '1.2.0']], $import->data);
		$this->assertSame('1.2.0+frag.abc', $import->version);
		$this->assertTrue($import->force);
	}//end testTheImportTakesTheDocumentAndVersionFromTheLoadedPair()
}//end class
