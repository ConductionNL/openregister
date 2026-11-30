<?php

/**
 * MagicMapper: a translatable string's column holds its language map.
 *
 * A translatable property is stored as `{"nl": "…", "en": "…"}`, longer than
 * any one of its texts. Its `maxLength` bounds each text, so the column is
 * TEXT; as a VARCHAR of the maxLength, dossiq's case type `shortName`
 * (translatable, maxLength 30) refused "Stichting of vereniging" (23
 * characters, 34 as a map) on MariaDB with "Data too long for column".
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The column a translatable string property gets.
 */
class MagicTranslatableStringColumnTest extends TestCase {

	/**
	 * The column MagicSchemaColumns builds for one property.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return array The column definition.
	 */
	private function column(array $propertyConfig): array {
		$columns = new MagicSchemaColumns(logger: $this->createMock(LoggerInterface::class));

		return $columns->forProperty(propertyName: 'shortName', propertyConfig: $propertyConfig);
	}//end column()

	/**
	 * A translatable string with a maxLength is TEXT, not a VARCHAR of that length.
	 *
	 * @return void
	 */
	public function testATranslatableStringWithAMaxLengthIsText(): void {
		$column = $this->column(['type' => 'string', 'maxLength' => 30, 'translatable' => true]);

		$this->assertSame('text', $column['type']);
		$this->assertArrayNotHasKey('length', $column);
		$this->assertGreaterThan(30, strlen(json_encode(['nl' => 'Stichting of vereniging'])));
	}//end testATranslatableStringWithAMaxLengthIsText()

	/**
	 * The same property without the flag keeps its VARCHAR of the maxLength.
	 *
	 * @return void
	 */
	public function testAPlainStringKeepsItsVarchar(): void {
		$column = $this->column(['type' => 'string', 'maxLength' => 30]);

		$this->assertSame('string', $column['type']);
		$this->assertSame(30, $column['length']);
		$this->assertTrue($column['index']);
	}//end testAPlainStringKeepsItsVarchar()

	/**
	 * A translatable string that says it is not keeps its VARCHAR too.
	 *
	 * @return void
	 */
	public function testAnExplicitlyUntranslatedStringKeepsItsVarchar(): void {
		$column = $this->column(['type' => 'string', 'maxLength' => 30, 'translatable' => false]);

		$this->assertSame('string', $column['type']);
		$this->assertSame(30, $column['length']);
	}//end testAnExplicitlyUntranslatedStringKeepsItsVarchar()

	/**
	 * A format column keeps its format's shape: the flag only lifts the maxLength.
	 *
	 * @return void
	 */
	public function testAFormattedTranslatableStringKeepsItsFormatShape(): void {
		$plain = $this->column(['type' => 'string', 'format' => 'date-time']);
		$translatable = $this->column(['type' => 'string', 'format' => 'date-time', 'translatable' => true, 'maxLength' => 30]);

		$this->assertSame($plain['type'], $translatable['type']);
	}//end testAFormattedTranslatableStringKeepsItsFormatShape()
}//end class
