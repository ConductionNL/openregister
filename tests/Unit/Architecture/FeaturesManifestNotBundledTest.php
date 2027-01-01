<?php

/**
 * The Features and Roadmap page reads its manifest from initial state, so the build never bundles it.
 *
 * A webpack import of docs/features.json puts the whole manifest into an entry chunk, and a
 * `prebuild` hook that produced it is the defect the change removed. The page gets the same data
 * from the server's initial state, so no source file and no npm script may name the file.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @spec openspec/specs/features-roadmap-menu/spec.md
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Pins that nothing under src/ imports docs/features.json and that no npm script builds it.
 */
class FeaturesManifestNotBundledTest extends TestCase {

	/**
	 * The frontend source files that could import the manifest.
	 *
	 * @return array<int, string> The paths of the .js, .ts and .vue files under src/.
	 */
	private function sourceFiles(): array {
		$root  = dirname(__DIR__, 3) . '/src';
		$files = [];
		$walk  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
		foreach ($walk as $file) {
			if (in_array($file->getExtension(), ['js', 'ts', 'vue'], true) === true) {
				$files[] = $file->getPathname();
			}
		}

		return $files;
	}

	/**
	 * No source file imports or requires the features manifest.
	 *
	 * @return void
	 */
	public function testNoSourceFileImportsTheFeaturesManifest(): void {
		$files = $this->sourceFiles();
		$this->assertNotEmpty($files);

		$importers = [];
		foreach ($files as $path) {
			$code = (string) file_get_contents($path);
			if (preg_match('#(import[^;\n]*from\s*|import\s*\(|require\s*\()\s*[\'"][^\'"]*features\.json[\'"]#', $code) === 1) {
				$importers[] = substr($path, (strlen(dirname(__DIR__, 3)) + 1));
			}
		}

		$this->assertSame([], $importers, 'These files import docs/features.json, which puts it in an entry chunk.');
	}

	/**
	 * No npm script produces the manifest before the build.
	 *
	 * @return void
	 */
	public function testNoNpmScriptBuildsTheFeaturesManifest(): void {
		$package = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/package.json'), true);
		$this->assertIsArray($package['scripts']);

		$scripts = array_filter(
			$package['scripts'],
			static fn (string $command, string $name): bool => ($name === 'prebuild' && str_contains($command, 'features') === true),
			ARRAY_FILTER_USE_BOTH
		);

		$this->assertSame([], $scripts, 'A prebuild hook for the features manifest was the defect this requirement removed.');
	}
}
