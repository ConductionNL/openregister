<?php

/**
 * Unit tests for PhpSizeShorthand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Support\PhpSizeShorthand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PHP size shorthand reads as the byte count PHP itself applies.
 *
 * @covers \OCA\OpenRegister\Support\PhpSizeShorthand
 */
class PhpSizeShorthandTest extends TestCase {

	/**
	 * Shorthand values and the bytes they mean.
	 *
	 * @return array<string, array{0: string, 1: int|null}>
	 */
	public static function sizes(): array {
		return [
			'plain bytes'       => ['2048', 2048],
			'kilobytes'         => ['8K', 8192],
			'megabytes, lower'  => ['512m', 536870912],
			'gigabytes'         => ['2G', 2147483648],
			'space before unit' => [' 3 M ', 3145728],
			'zero'              => ['0', 0],
			'unlimited'         => ['-1', -1],
			'empty'             => ['', null],
			'blank'             => ['   ', null],
			'no number'         => ['M', null],
		];
	}

	#[DataProvider('sizes')]
	public function testToBytes(string $value, ?int $expected): void {
		$this->assertSame($expected, PhpSizeShorthand::toBytes($value));
	}
}//end class
