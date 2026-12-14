<?php

/**
 * OdtLogoSvgFrameTest: an SVG without a usable size draws in a square frame.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use OCA\OpenRegister\Service\Export\Odt\OdtLogo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * OdtLogo::fromBytes() for SVGs whose size is missing or unusable.
 */
#[CoversClass(OdtLogo::class)]
class OdtLogoSvgFrameTest extends TestCase {

	/**
	 * An SVG with neither a size nor a viewBox, or with a viewBox of the wrong shape or a zero size, is square.
	 *
	 * @return void
	 */
	public function testAnSvgWithoutAUsableSizeIsSquare(): void {
		$svgs = [
			'<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>',
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200"><rect width="1" height="1"/></svg>',
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0,0,0,50"><rect width="1" height="1"/></svg>',
			'<svg xmlns="http://www.w3.org/2000/svg" width="40"><rect width="1" height="1"/></svg>',
		];
		foreach ($svgs as $svg) {
			$logo = OdtLogo::fromBytes($svg);
			$this->assertNotNull($logo, $svg);
			$this->assertSame($logo->heightCm, $logo->widthCm, $svg);
		}
	}//end testAnSvgWithoutAUsableSizeIsSquare()

	/**
	 * A viewBox separated by commas sizes the frame like one separated by spaces.
	 *
	 * @return void
	 */
	public function testACommaSeparatedViewBoxSizesTheFrame(): void {
		$comma = OdtLogo::fromBytes('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0,0,100,50"><rect width="1" height="1"/></svg>');
		$space = OdtLogo::fromBytes('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 50"><rect width="1" height="1"/></svg>');
		$this->assertNotNull($comma);
		$this->assertNotNull($space);
		$this->assertSame($space->widthCm, $comma->widthCm);
		$this->assertSame(round($comma->heightCm * 2, 3), $comma->widthCm);
	}//end testACommaSeparatedViewBoxSizesTheFrame()

	/**
	 * A plain href to a fragment is kept, a plain href elsewhere refuses the logo.
	 *
	 * @return void
	 */
	public function testAPlainHrefIsJudgedByItsTarget(): void {
		$svg = static fn (string $inner): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">' . $inner . '</svg>';
		$this->assertNotNull(OdtLogo::fromBytes($svg('<use href=" #a"/><rect id="a" width="1" height="1"/>')));
		$this->assertNull(OdtLogo::fromBytes($svg('<use href="other.svg#a"/>')));
	}//end testAPlainHrefIsJudgedByItsTarget()
}//end class
