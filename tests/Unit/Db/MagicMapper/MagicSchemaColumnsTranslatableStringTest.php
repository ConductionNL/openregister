<?php

/**
 * MagicSchemaColumns: a translatable string property stores a language map,
 * so its column is TEXT whatever its maxLength.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Dossiq's caseType.shortName (maxLength 30, translatable) was a VARCHAR(30);
 * the stored `{"nl":"Stichting of vereniging"}` is 32 characters and
 * PostgreSQL refused the package install.
 */
class MagicSchemaColumnsTranslatableStringTest extends TestCase {
	private function column(array $config): array {
		return (new MagicSchemaColumns(logger: $this->createMock(LoggerInterface::class)))->forProperty(propertyName: 'shortName', propertyConfig: $config);
	}//end column()

	public function testATranslatableStringIsText(): void {
		$column = $this->column(['type' => 'string', 'maxLength' => 30, 'translatable' => true]);

		$this->assertSame('text', $column['type']);
		$this->assertArrayNotHasKey('length', $column);
		$this->assertTrue($column['nullable']);
	}//end testATranslatableStringIsText()

	public function testAPlainStringKeepsItsLength(): void {
		$column = $this->column(['type' => 'string', 'maxLength' => 30]);

		$this->assertSame('string', $column['type']);
		$this->assertSame(30, $column['length']);
	}//end testAPlainStringKeepsItsLength()

	public function testADigitStringMaxLengthKeepsItsLength(): void {
		$column = $this->column(['type' => 'string', 'maxLength' => '80']);

		$this->assertSame('string', $column['type']);
		$this->assertSame(80, $column['length']);
	}//end testADigitStringMaxLengthKeepsItsLength()

	public function testAMaxLengthThatIsNoWholeNumberIsText(): void {
		$this->assertSame('text', $this->column(['type' => 'string', 'maxLength' => '1); DROP TABLE x; --'])['type']);
		$this->assertSame('text', $this->column(['type' => 'string', 'maxLength' => 0])['type']);
		$this->assertSame('text', $this->column(['type' => 'string', 'maxLength' => 12.5])['type']);
	}//end testAMaxLengthThatIsNoWholeNumberIsText()

	public function testATranslatableStringWithAFormatIsText(): void {
		$this->assertSame('text', $this->column(['type' => 'string', 'format' => 'email', 'translatable' => true])['type']);
	}//end testATranslatableStringWithAFormatIsText()
}//end class
