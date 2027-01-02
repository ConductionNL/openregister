<?php

/**
 * RawObjectFieldFilterTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\ObjectFieldColumn;
use OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A raw object-field filter quotes every value as a string through the connection, one at a time or as a list.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
class RawObjectFieldFilterTest extends TestCase {

	/**
	 * A filter whose connection quotes in single quotes, doubling an inner quote.
	 *
	 * @return RawObjectFieldFilter
	 */
	private static function filter(): RawObjectFieldFilter {
		$connection = new class {

			/**
			 * Quote a value.
			 *
			 * @param string $value The value.
			 *
			 * @return string
			 */
			public function quote(string $value): string {
				return "'" . str_replace("'", "''", $value) . "'";
			}//end quote()
		};

		return new RawObjectFieldFilter(column: new ObjectFieldColumn(name: '"status"', propertyType: 'string'), connection: $connection, isPostgres: true);
	}//end filter()

	public function testAValueIsQuotedAsAString(): void {
		$filter = self::filter();

		$this->assertSame("'open'", $filter->quote('open'));
		$this->assertSame("'42'", $filter->quote(42));
		$this->assertSame("'o''brien'", $filter->quote("o'brien"));
		$this->assertSame("''", $filter->quote(null));
	}//end testAValueIsQuotedAsAString()

	public function testAListIsQuotedValueByValue(): void {
		$this->assertSame("'open', 'closed', '3'", self::filter()->quoteList(['open', 'closed', 3]));
		$this->assertSame('', self::filter()->quoteList([]));
	}//end testAListIsQuotedValueByValue()

	public function testItIsNotTranslatableByDefault(): void {
		$filter = self::filter();

		$this->assertFalse($filter->translatable);
		$this->assertSame('"status"', $filter->quotedCol);
	}//end testItIsNotTranslatableByDefault()
}//end class
