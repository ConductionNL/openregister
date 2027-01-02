<?php

/**
 * Direct test of the stateless reference register reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Query\ReferenceFilterParser;
use OCA\OpenRegister\Service\Query\ReferenceRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins ReferenceRegister::of and that ReferenceFilterParser::registerOf answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Query\ReferenceRegister::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\ReferenceFilterParser::class)]
final class ReferenceRegisterTest extends TestCase {

	/**
	 * Declarations and the register they name.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function declarations(): array {
		return [
			'none'                       => [[], null],
			'on the property'            => [['register' => ' zaken '], 'zaken'],
			'an id'                      => [['register' => 7], '7'],
			'on items'                   => [['items' => ['register' => 'klanten']], 'klanten'],
			'property wins over items'   => [['register' => 'a', 'items' => ['register' => 'b']], 'a'],
			'blank property, items used' => [['register' => '  ', 'items' => ['register' => 'b']], 'b'],
			'not a text or id'           => [['register' => ['x'], 'items' => ['register' => 1.5]], null],
		];
	}//end declarations()

	/**
	 * The register a declaration names, the same from both entry points.
	 *
	 * @param array<string, mixed> $config   The declaration.
	 * @param string|null          $expected The register.
	 *
	 * @return void
	 */
	#[DataProvider('declarations')]
	public function testTheRegisterADeclarationNames(array $config, ?string $expected): void {
		$this->assertSame($expected, ReferenceRegister::of($config));
		$this->assertSame($expected, ReferenceFilterParser::registerOf($config));
	}//end testTheRegisterADeclarationNames()
}//end class
