<?php

/**
 * LiteralOrder: the order of a value node and a bound literal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\LiteralOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiteralOrder::class)]
final class LiteralOrderTest extends TestCase {

	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * Numbers of different XSD types compare by value.
	 *
	 * @return void
	 */
	public function testNumbersCompareAcrossTypes(): void {
		$order = new LiteralOrder();
		$value = new Literal('10', null, self::XSD.'integer');

		$this->assertSame(1, $order->compare(value: $value, bound: ['type' => 'literal', 'value' => '9.5', 'datatype' => self::XSD.'decimal']));
		$this->assertSame(0, $order->compare(value: $value, bound: ['type' => 'literal', 'value' => '10', 'datatype' => self::XSD.'double']));
		$this->assertSame(-1, $order->compare(value: $value, bound: ['type' => 'literal', 'value' => '11', 'datatype' => self::XSD.'integer']));
	}//end testNumbersCompareAcrossTypes()

	/**
	 * Dates compare as dates; a zoned and an unzoned date do not compare.
	 *
	 * @return void
	 */
	public function testDatesAndTimeZones(): void {
		$order = new LiteralOrder();
		$value = new Literal('2026-02-01', null, self::XSD.'date');

		$this->assertSame(1, $order->compare(value: $value, bound: ['type' => 'literal', 'value' => '2026-01-31', 'datatype' => self::XSD.'date']));
		$this->assertNull($order->compare(value: $value, bound: ['type' => 'literal', 'value' => '2026-01-31Z', 'datatype' => self::XSD.'date']));
	}//end testDatesAndTimeZones()

	/**
	 * Different kinds, an IRI or an IRI bound do not compare.
	 *
	 * @return void
	 */
	public function testIncomparableTerms(): void {
		$order = new LiteralOrder();
		$date  = new Literal('2026-02-01', null, self::XSD.'date');

		$this->assertNull($order->compare(value: $date, bound: ['type' => 'literal', 'value' => '3', 'datatype' => self::XSD.'integer']));
		$this->assertNull($order->compare(value: new Resource('http://example.org/x'), bound: ['type' => 'literal', 'value' => '3']));
		$this->assertNull($order->compare(value: $date, bound: ['type' => 'uri', 'value' => 'http://example.org/x']));
		$this->assertSame(-1, $order->compare(value: new Literal('a'), bound: ['type' => 'literal', 'value' => 'b']));
	}//end testIncomparableTerms()
}//end class
