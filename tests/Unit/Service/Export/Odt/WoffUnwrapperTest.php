<?php

/**
 * WoffUnwrapper: a WOFF 1.0 file unwraps to the sfnt font it carries, or to nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use OCA\OpenRegister\Service\Export\Odt\WoffUnwrapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
#[CoversClass(WoffUnwrapper::class)]
class WoffUnwrapperTest extends TestCase {

	/**
	 * A WOFF file around the given tables, each stored as given with its tag, original length and checksum.
	 *
	 * @param array<int, array{0: string, 1: string, 2: int, 3: int}> $tables Per table: tag, stored bytes, original length, checksum.
	 * @param int                                                      $flavor The sfnt flavour.
	 *
	 * @return string The WOFF bytes.
	 */
	private static function woff(array $tables, int $flavor = 0x00010000): string {
		$count     = count($tables);
		$directory = '';
		$body      = '';
		$offset    = 44 + (20 * $count);
		foreach ($tables as [$tag, $stored, $origLength, $checksum]) {
			$directory .= pack('a4NNNN', $tag, $offset + strlen($body), strlen($stored), $origLength, $checksum);
			$body      .= $stored;
		}

		$size = 44 + strlen($directory) + strlen($body);

		return 'wOFF'.pack('NNnnN', $flavor, $size, $count, 0, 100).str_repeat("\x00", 24).$directory.$body;
	}//end woff()

	/**
	 * A stored and a compressed table are rebuilt into an sfnt font with its offset table, directory and padded tables.
	 *
	 * @return void
	 */
	public function testItRebuildsTheSfntFromStoredAndCompressedTables(): void {
		$plain      = 'abcde';
		$compressed = str_repeat('z', 64);
		$woff       = self::woff(
			[
				['head', $plain, 5, 0x11111111],
				['glyf', (string) gzcompress($compressed, 9), 64, 0x22222222],
			]
		);

		$sfnt = (new WoffUnwrapper())->sfnt($woff);

		// Offset table: flavour, two tables, searchRange 32, entrySelector 1, rangeShift 0.
		$expected  = pack('Nnnnn', 0x00010000, 2, 32, 1, 0);
		$expected .= 'head'.pack('NNN', 0x11111111, 44, 5);
		$expected .= 'glyf'.pack('NNN', 0x22222222, 52, 64);
		$expected .= $plain."\x00\x00\x00".$compressed;
		$this->assertSame($expected, $sfnt);
	}//end testItRebuildsTheSfntFromStoredAndCompressedTables()

	/**
	 * A header that does not describe the file, or names no table, gives no font.
	 *
	 * @return void
	 */
	public function testAMalformedHeaderGivesNoFont(): void {
		$unwrapper = new WoffUnwrapper();
		$woff      = self::woff([['head', 'abcd', 4, 0]]);

		$this->assertNull($unwrapper->sfnt(substr($woff, 0, 40)), 'too short for a header');
		$this->assertNull($unwrapper->sfnt($woff.'x'), 'length does not match the file');
		$this->assertNull($unwrapper->sfnt(self::woff([])), 'no tables');
	}//end testAMalformedHeaderGivesNoFont()

	/**
	 * A table that grows when inflated past its declared length, or does not inflate, gives no font.
	 *
	 * @return void
	 */
	public function testATableThatDoesNotInflateToItsLengthGivesNoFont(): void {
		$unwrapper = new WoffUnwrapper();

		$this->assertNull($unwrapper->sfnt(self::woff([['glyf', 'not-zlib', 64, 0]])), 'not zlib');
		$this->assertNull($unwrapper->sfnt(self::woff([['glyf', 'abcdef', 4, 0]])), 'stored longer than its original');
	}//end testATableThatDoesNotInflateToItsLengthGivesNoFont()
}//end class
