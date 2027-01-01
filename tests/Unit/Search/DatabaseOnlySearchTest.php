<?php

/**
 * Guards the "database is the only search path" requirements: no external
 * search-index step on save and no server-side highlight payload.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Search
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use FilesystemIterator;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
#[CoversNothing]
class DatabaseOnlySearchTest extends TestCase {

	/**
	 * The lib/ source files, as path => contents.
	 *
	 * @param string $root The directory to scan.
	 *
	 * @return array<string,string>
	 */
	private function sources(string $root): array {
		$files = [];
		$walk  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
		foreach ($walk as $file) {
			if ($file->getExtension() === 'php') {
				$files[$file->getPathname()] = (string)file_get_contents($file->getPathname());
			}
		}

		return $files;
	}//end sources()

	/**
	 * Names of the files whose source matches the pattern.
	 *
	 * @param string $root    The directory to scan.
	 * @param string $pattern The regular expression.
	 *
	 * @return array<int,string>
	 */
	private function filesMatching(string $root, string $pattern): array {
		$hits = [];
		foreach ($this->sources($root) as $path => $source) {
			if (preg_match($pattern, $source) === 1) {
				$hits[] = substr($path, strlen($root) + 1);
			}
		}

		return $hits;
	}//end filesMatching()

	/**
	 * Saving an object persists it to its magic table only: no class declares an index step.
	 *
	 * @return void
	 */
	public function testNoClassDeclaresAnExternalIndexingStep(): void {
		$root = dirname(__DIR__, 3) . '/lib';

		$this->assertSame([], $this->filesMatching($root, '/function\s+(indexObject|bulkIndexObjects)\s*\(/i'));
		$this->assertFalse(method_exists(ObjectService::class, 'indexObject'));
		$this->assertFalse(method_exists(ObjectService::class, 'bulkIndexObjects'));
	}//end testNoClassDeclaresAnExternalIndexingStep()

	/**
	 * Highlighting is the frontend's job: nothing on the server writes a `_highlights` key.
	 *
	 * @return void
	 */
	public function testNothingEmitsAHighlightsKey(): void {
		$root = dirname(__DIR__, 3) . '/lib';

		$this->assertSame([], $this->filesMatching($root, '/[\'"]_highlights[\'"]/'));
	}//end testNothingEmitsAHighlightsKey()
}//end class
