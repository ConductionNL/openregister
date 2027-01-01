<?php

/**
 * XmlNamedValue test.
 *
 * A property name travels with its value, and each entry of a list keeps the
 * name while taking its own value.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\Export\XmlNamedValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(XmlNamedValue::class)]
class XmlNamedValueTest extends TestCase {

	public function testItHoldsTheNameAndTheValue(): void {
		$property = new XmlNamedValue(name: 'tags', value: ['a', 'b']);

		$this->assertSame('tags', $property->name);
		$this->assertSame(['a', 'b'], $property->value);
	}//end testItHoldsTheNameAndTheValue()

	public function testWithValueKeepsTheNameAndLeavesTheOriginalAlone(): void {
		$property = new XmlNamedValue(name: 'tags', value: ['a', 'b']);

		$entry = $property->withValue(value: 'a');

		$this->assertNotSame($property, $entry);
		$this->assertSame('tags', $entry->name);
		$this->assertSame('a', $entry->value);
		$this->assertSame(['a', 'b'], $property->value);
	}//end testWithValueKeepsTheNameAndLeavesTheOriginalAlone()

	public function testWithValueKeepsANullValue(): void {
		$entry = (new XmlNamedValue(name: 'note', value: 'x'))->withValue(value: null);

		$this->assertSame('note', $entry->name);
		$this->assertNull($entry->value);
	}//end testWithValueKeepsANullValue()
}//end class
