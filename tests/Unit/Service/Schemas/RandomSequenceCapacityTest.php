<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Schemas\RandomSequenceCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The code space of a random sequence is base to the power length, refused
 * below one symbol of length and above 2^60 so every step fits 64 bits.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(RandomSequenceCode::class)]
final class RandomSequenceCapacityTest extends TestCase {

	/**
	 * @return array<string, array{0: int, 1: int, 2: int}>
	 */
	public static function capacities(): array {
		return [
			'one digit' => [10, 1, 10],
			'six digits' => [10, 6, 1000000],
			'base 32, length 4' => [32, 4, 1048576],
			'base 2 up to the limit' => [2, 60, 1 << 60],
			'base 1' => [1, 100, 1],
		];
	}//end capacities()

	#[DataProvider('capacities')]
	public function testTheCapacityIsBaseToThePowerLength(int $base, int $length, int $capacity): void {
		$this->assertSame($capacity, RandomSequenceCode::capacityOf(base: $base, length: $length));
	}//end testTheCapacityIsBaseToThePowerLength()

	/**
	 * @return array<string, array{0: int, 1: int, 2: string}>
	 */
	public static function refused(): array {
		return [
			'length zero' => [10, 0, 'length of at least one'],
			'negative length' => [10, -3, 'length of at least one'],
			'one past the limit' => [2, 61, 'too large'],
			'base 36, length 12' => [36, 12, 'too large'],
		];
	}//end refused()

	#[DataProvider('refused')]
	public function testOutsideTheBoundsIsRefused(int $base, int $length, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		RandomSequenceCode::capacityOf(base: $base, length: $length);
	}//end testOutsideTheBoundsIsRefused()
}//end class
