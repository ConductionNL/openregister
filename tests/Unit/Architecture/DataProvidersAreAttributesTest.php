<?php

/**
 * Unit tests declare their data with attributes, never with docblock metadata.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * No file under tests/Unit carries a `@dataProvider`, `@testWith` or `@test` docblock tag.
 *
 * PHPUnit 10 reads a method's docblock tags only when the method has no
 * attribute at all, and PHPUnit 11 stops reading them. A docblock provider
 * then silently stops providing data, so the suite moved onto
 * `#[DataProvider]` (6 Dec 2026, #12925); this test keeps it there.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#requirement-use-data-providers-for-parameterized-scenarios
 */
class DataProvidersAreAttributesTest extends TestCase {

	/**
	 * A docblock line that declares test data or marks a test.
	 */
	private const DOCBLOCK_DATA = '/^\s*(?:\/\*\*)?\s*\*?\s*@(dataProvider|testWith|test)\b/m';

	/**
	 * Every unit test file declares its data sets with attributes.
	 *
	 * @return void
	 */
	public function testNoUnitTestDeclaresDataInItsDocblock(): void {
		$root = dirname(__DIR__);
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php' || $file->getPathname() === __FILE__) {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			if (preg_match_all(self::DOCBLOCK_DATA, $source, $matches) > 0) {
				$found[] = substr($file->getPathname(), strlen($root) + 1).' (@'.implode(', @', array_unique($matches[1])).')';
			}
		}

		sort($found);
		// Positional: PHPUnit's API is @no-named-arguments.
		$this->assertSame([], $found, 'Use #[DataProvider(...)] or a test-prefixed name instead of a docblock tag in: '.implode('; ', $found));
	}//end testNoUnitTestDeclaresDataInItsDocblock()
}//end class
