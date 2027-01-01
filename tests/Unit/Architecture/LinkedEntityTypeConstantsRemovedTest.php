<?php

declare(strict_types=1);

/**
 * The hardcoded linked-entity type constants stay removed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Integration discovery and linked-type validation are driven by the
 * integration registry, so neither `TYPE_COLUMN_MAP` nor
 * `VALID_LINKED_TYPES` may come back in the backend or the frontend.
 *
 */
#[CoversNothing]
class LinkedEntityTypeConstantsRemovedTest extends TestCase {

	/**
	 * The constant names that must not appear.
	 */
	private const REMOVED = ['TYPE_COLUMN_MAP', 'VALID_LINKED_TYPES'];

	/**
	 * The source files of one directory that mention a removed constant, by relative path.
	 *
	 * @param string $directory The directory below the app root.
	 *
	 * @return array<int, string> The files with a match.
	 */
	public static function filesNaming(string $directory): array {
		$root  = dirname(__DIR__, 3);
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (in_array($file->getExtension(), ['php', 'js', 'ts', 'vue'], true) === false) {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			foreach (self::REMOVED as $name) {
				if (str_contains($source, $name) === true) {
					$found[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . $name;
				}
			}
		}

		sort($found);
		return $found;
	}//end filesNaming()

	/**
	 * Neither constant is declared or read anywhere in lib/ or src/.
	 *
	 * @spec openspec/specs/cleanup-linked-entity-type-map/spec.md#scenario-grep-confirms-absence
	 *
	 * @return void
	 */
	public function testGrepConfirmsAbsence(): void {
		$this->assertSame([], array_merge(self::filesNaming(directory: 'lib'), self::filesNaming(directory: 'src')));
	}//end testGrepConfirmsAbsence()
}//end class
