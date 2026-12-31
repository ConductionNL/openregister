<?php

/**
 * Direct tests for ObjectVersionHandler::initialVersionFor(): a non-blank candidate is kept, trimmed; otherwise
 * the object starts at 0.0.1.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\ObjectVersionHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
final class ObjectVersionInitialVersionForTest extends TestCase {

	/**
	 * The initial version for a candidate.
	 *
	 * @param string|null $candidate The candidate version.
	 * @param string      $expected  The initial version.
	 *
	 * @return void
	 */
	#[DataProvider('candidates')]
	public function testTheInitialVersion(?string $candidate, string $expected): void {
		$this->assertSame($expected, (new ObjectVersionHandler())->initialVersionFor($candidate));
	}

	/**
	 * @return array<string, array{0: string|null, 1: string}>
	 */
	public static function candidates(): array {
		return [
			'none'          => [null, '0.0.1'],
			'empty'         => ['', '0.0.1'],
			'blank'         => [" \t ", '0.0.1'],
			'kept'          => ['2.4.0', '2.4.0'],
			'trimmed'       => ['  1.0.0 ', '1.0.0'],
			'not semver'    => ['v7', 'v7'],
			'zero is kept'  => ['0', '0'],
		];
	}

	/**
	 * The default is the class constant.
	 *
	 * @return void
	 */
	public function testTheDefaultIsTheConstant(): void {
		$this->assertSame(ObjectVersionHandler::INITIAL_VERSION, (new ObjectVersionHandler())->initialVersionFor(null));
	}
}//end class
