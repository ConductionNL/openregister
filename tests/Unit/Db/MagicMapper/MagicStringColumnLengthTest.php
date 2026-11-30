<?php

/**
 * MagicStringColumnLength: a string's maxLength bounds its column unless it is translatable.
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

use OCA\OpenRegister\Db\MagicMapper\MagicStringColumnLength;
use PHPUnit\Framework\TestCase;

/**
 * The length bound of a string column.
 */
class MagicStringColumnLengthTest extends TestCase {

	/**
	 * A plain string is bounded by its maxLength.
	 *
	 * @return void
	 */
	public function testAPlainStringIsBoundedByItsMaxLength(): void {
		$this->assertSame(30, (new MagicStringColumnLength())->forProperty(propertyConfig: ['maxLength' => 30]));
	}//end testAPlainStringIsBoundedByItsMaxLength()

	/**
	 * A translatable string is bounded by nothing, whatever its maxLength.
	 *
	 * @return void
	 */
	public function testATranslatableStringIsUnbounded(): void {
		$this->assertNull((new MagicStringColumnLength())->forProperty(propertyConfig: ['maxLength' => 30, 'translatable' => true]));
	}//end testATranslatableStringIsUnbounded()

	/**
	 * A string without a maxLength is unbounded, translatable or not.
	 *
	 * @return void
	 */
	public function testAStringWithoutAMaxLengthIsUnbounded(): void {
		$this->assertNull((new MagicStringColumnLength())->forProperty(propertyConfig: []));
		$this->assertNull((new MagicStringColumnLength())->forProperty(propertyConfig: ['translatable' => false]));
	}//end testAStringWithoutAMaxLengthIsUnbounded()
}//end class
