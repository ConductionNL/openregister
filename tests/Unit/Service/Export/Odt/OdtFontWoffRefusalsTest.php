<?php

/**
 * OdtFont: WOFF files that do not unwrap to a usable font, and a font too short to be one.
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
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use OCA\OpenRegister\Service\Export\Odt\OdtFont;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Export\Odt\OdtFont::class)]
#[CoversClass(\OCA\OpenRegister\Service\Export\Odt\WoffUnwrapper::class)]
class OdtFontWoffRefusalsTest extends TestCase {

	/**
	 * A WOFF file around the given tables.
	 *
	 * @param array<int, array{0: string, 1: int, 2: int|null}> $tables Per table: the stored bytes, the declared original length, and an offset override.
	 *
	 * @return string The WOFF bytes.
	 */
	private static function woff(array $tables): string {
		$count     = count($tables);
		$directory = '';
		$body      = '';
		$offset    = 44 + (20 * $count);
		foreach ($tables as $index => [$stored, $origLength, $at]) {
			$directory .= pack('a4NNNN', 'tb'.$index.'x', ($at ?? $offset + strlen($body)), strlen($stored), $origLength, 0);
			$body      .= $stored;
		}

		$size = 44 + strlen($directory) + strlen($body);

		return 'wOFF'.pack('NNnnN', 0x00010000, $size, $count, 0, 100).str_repeat("\x00", 24).$directory.$body;
	}//end woff()

	/**
	 * Bytes too short to hold a font header are no font.
	 *
	 * @return void
	 */
	public function testBytesTooShortForAFontAreRefused(): void {
		$this->assertNull(OdtFont::fromBytes(OdtFont::ROLE_BODY, 'Inter', "\x00\x01\x00\x00abc"));
	}//end testBytesTooShortForAFontAreRefused()

	/**
	 * A table placed past the end of the file is refused.
	 *
	 * @return void
	 */
	public function testATablePastTheEndIsRefused(): void {
		$this->assertNull(OdtFont::fromBytes(OdtFont::ROLE_BODY, 'Inter', self::woff([['abcd', 4, 10000]])));
	}//end testATablePastTheEndIsRefused()

	/**
	 * A compressed table that inflates to less than it declares is refused.
	 *
	 * @return void
	 */
	public function testATableThatInflatesShortIsRefused(): void {
		$this->assertNull(OdtFont::fromBytes(OdtFont::ROLE_BODY, 'Inter', self::woff([[(string) gzcompress('abc'), 64, null]])));
	}//end testATableThatInflatesShortIsRefused()

	/**
	 * Tables that each fit but together unwrap past the size cap are refused.
	 *
	 * @return void
	 */
	public function testTablesThatUnwrapPastTheCapAreRefused(): void {
		$half   = (int) (OdtFont::MAX_BYTES * 0.6);
		$zeroes = (string) gzcompress(str_repeat("\x00", $half), 9);

		$this->assertNull(OdtFont::fromBytes(OdtFont::ROLE_BODY, 'Inter', self::woff([[$zeroes, $half, null], [$zeroes, $half, null]])));
	}//end testTablesThatUnwrapPastTheCapAreRefused()

	/**
	 * The same builder makes a WOFF that does unwrap, so the refusals above are the refusals asked for.
	 *
	 * @return void
	 */
	public function testAWellFormedWoffUnwraps(): void {
		$sfnt = "\x00\x01\x00\x00".pack('n', 1).str_repeat("\x00", 6).str_repeat('t', 16);

		$font = OdtFont::fromBytes(OdtFont::ROLE_BODY, 'Inter', self::woff([[(string) gzcompress($sfnt), strlen($sfnt), null]]));

		$this->assertInstanceOf(OdtFont::class, $font);
	}//end testAWellFormedWoffUnwraps()
}//end class
