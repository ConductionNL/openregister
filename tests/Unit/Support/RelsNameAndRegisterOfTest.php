<?php

/**
 * Direct tests for two small static helpers no test named:
 * OoxmlPartNames::relsName() and ReferenceFilterParser::registerOf().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames;
use OCA\OpenRegister\Service\Query\ReferenceFilterParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\ReferenceFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferenceRegister::class)]
final class RelsNameAndRegisterOfTest extends TestCase {

	/**
	 * A part beside the root gets _rels/ at the root; a nested part gets it in its own folder.
	 *
	 * @return void
	 */
	public function testRelsNameSitsBesideThePart(): void {
		$this->assertSame('_rels/[Content_Types].xml.rels', OoxmlPartNames::relsName('[Content_Types].xml'));
		$this->assertSame('word/_rels/document.xml.rels', OoxmlPartNames::relsName('word/document.xml'));
		$this->assertSame('xl/worksheets/_rels/sheet1.xml.rels', OoxmlPartNames::relsName('xl/worksheets/sheet1.xml'));
	}//end testRelsNameSitsBesideThePart()

	/**
	 * Reference configs and the register each names.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function referenceConfigs(): array {
		return [
			'top-level slug'                => [['register' => 'zaken'], 'zaken'],
			'top-level slug is trimmed'     => [['register' => ' zaken '], 'zaken'],
			'top-level id'                  => [['register' => 7], '7'],
			'array items register'          => [['items' => ['register' => 'klanten']], 'klanten'],
			'top level wins over items'     => [['register' => 'zaken', 'items' => ['register' => 'klanten']], 'zaken'],
			'blank top level falls through' => [['register' => '  ', 'items' => ['register' => 'klanten']], 'klanten'],
			'float is not a register'       => [['register' => 7.0], null],
			'list is not a register'        => [['register' => ['zaken']], null],
			'items not an array'            => [['items' => 'klanten'], null],
			'nothing'                       => [[], null],
		];
	}//end referenceConfigs()

	/**
	 * registerOf reads the top-level register first, then the array items' register.
	 *
	 * @param array<string, mixed> $config   The property config.
	 * @param string|null          $expected The register, or null.
	 *
	 * @return void
	 */
	#[DataProvider('referenceConfigs')]
	public function testRegisterOf(array $config, ?string $expected): void {
		$this->assertSame($expected, ReferenceFilterParser::registerOf($config));
	}//end testRegisterOf()
}//end class
