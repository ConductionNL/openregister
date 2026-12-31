<?php

/**
 * Mapping evaluation is implemented once: exactly one MappingService class exists in OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/flow-mapping/spec.md#scenario-no-second-implementation-remains
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Service\MappingService;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Searching the code for a mapping service finds one class, and it is the one callers resolve.
 */
final class OneMappingServiceTest extends TestCase {

	/**
	 * The files under lib/ that declare a class named MappingService.
	 *
	 * @return array<int, string> Paths relative to the repository root.
	 */
	private function declaringFiles(): array {
		$root     = dirname(path: __DIR__, levels: 3);
		$iterator = new RecursiveIteratorIterator(
			iterator: new RecursiveDirectoryIterator(directory: $root.'/lib', flags: RecursiveDirectoryIterator::SKIP_DOTS)
		);
		$found    = [];
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents(filename: $file->getPathname());
			if (preg_match(pattern: '/^\s*(?:final\s+|abstract\s+)?class\s+MappingService\b/m', subject: $source) === 1) {
				$found[] = substr(string: $file->getPathname(), offset: (strlen(string: $root) + 1));
			}
		}

		sort(array: $found);

		return $found;
	}//end declaringFiles()

	/**
	 * Scenario "No second implementation remains": one class named MappingService is declared, in lib/Service.
	 *
	 * @return void
	 */
	public function testExactlyOneMappingServiceClassIsDeclared(): void {
		$this->assertSame(expected: ['lib/Service/MappingService.php'], actual: $this->declaringFiles());
		$this->assertTrue(condition: class_exists(class: MappingService::class));
	}//end testExactlyOneMappingServiceClassIsDeclared()
}//end class
