<?php

/**
 * RedactionRegionCutter: the marker-delimited regions the route readers search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\RedactionRegionCutter;
use PHPUnit\Framework\TestCase;

/**
 * Every region between two markers, and an unclosed one running to the end.
 */
final class RedactionRegionCutterTest extends TestCase {

	/**
	 * The regions of a haystack, through the trait's private method.
	 *
	 * @param string                      $haystack The text.
	 * @param array{0: string, 1: string} $markers  The opening and the closing marker.
	 *
	 * @return string The regions.
	 */
	private function regions(string $haystack, array $markers): string {
		$cutter = new class {
			use RedactionRegionCutter;

			/**
			 * Expose the trait's method.
			 *
			 * @param string                      $haystack The text.
			 * @param array{0: string, 1: string} $markers  The markers.
			 *
			 * @return string The regions.
			 */
			public function cut(string $haystack, array $markers): string {
				return $this->between(haystack: $haystack, markers: $markers);
			}//end cut()
		};

		return $cutter->cut(haystack: $haystack, markers: $markers);
	}//end regions()

	/**
	 * Every closed region is returned with its markers, each on its own line.
	 *
	 * @return void
	 */
	public function testEveryRegionIsCut(): void {
		self::assertSame(
			expected: "<a>one</a>\n<a>two</a>\n",
			actual: $this->regions(haystack: 'x<a>one</a>y<a>two</a>z', markers: ['<a>', '</a>'])
		);
	}//end testEveryRegionIsCut()

	/**
	 * An opening marker without a closing one runs to the end of the text.
	 *
	 * @return void
	 */
	public function testAnUnclosedRegionRunsToTheEnd(): void {
		self::assertSame(
			expected: "<a>one</a>\n<a>open end",
			actual: $this->regions(haystack: '<a>one</a> <a>open end', markers: ['<a>', '</a>'])
		);
	}//end testAnUnclosedRegionRunsToTheEnd()

	/**
	 * Text without the opening marker has no regions, and the closing marker is looked for after the opening one.
	 *
	 * @return void
	 */
	public function testNoOpeningMarkerIsNoRegion(): void {
		self::assertSame(expected: '', actual: $this->regions(haystack: 'plain </a> text', markers: ['<a>', '</a>']));
		self::assertSame(expected: "/info<<x>>\n", actual: $this->regions(haystack: '>> /info<<x>>', markers: ['/info<<', '>>']));
	}//end testNoOpeningMarkerIsNoRegion()
}//end class
