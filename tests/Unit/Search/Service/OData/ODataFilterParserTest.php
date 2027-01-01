<?php

/**
 * ODataFilterParser: the comparisons of an OData `$filter`, and what it refuses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\OData
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\OData\ODataFilterParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tokens, literals, `and`, brackets, and every refusal by its message.
 */
#[CoversClass(ODataFilterParser::class)]
final class ODataFilterParserTest extends TestCase {

	/**
	 * Comparisons joined by `and`, in brackets too, with every literal type read to its PHP value.
	 *
	 * @return void
	 */
	public function testComparisonsReadEveryLiteralType(): void {
		$filter = "name eq 'O''Brien' and (age ge 18 and score lt -1.5) AND active eq TRUE and born le 2025-01-31T10:00:00Z";

		self::assertSame(
			expected: [
				['name', 'eq', "O'Brien"],
				['age', 'ge', 18],
				['score', 'lt', -1.5],
				['active', 'eq', true],
				['born', 'le', '2025-01-31T10:00:00Z'],
			],
			actual: (new ODataFilterParser())->comparisons(filter: $filter)
		);
	}//end testComparisonsReadEveryLiteralType()

	/**
	 * One parser reads a second filter from the start, not where the first one ended; operators come out lower case.
	 *
	 * @return void
	 */
	public function testAParserCanReadASecondFilter(): void {
		$parser = new ODataFilterParser();
		$parser->comparisons(filter: 'a eq 1 and b eq 2');

		self::assertSame(expected: [['c', 'ne', false]], actual: $parser->comparisons(filter: 'c NE false'));
	}//end testAParserCanReadASecondFilter()

	/**
	 * Filters refused, and the message part that names why.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refusals(): array {
		return [
			'or'                 => ["a eq 1 or b eq 2", '"or" is not supported'],
			'not'                => ["not a eq 1", '"not" is not supported here'],
			'function'           => ["contains(a, 'x')", 'the function contains() is not supported'],
			'unknown operator'   => ['a has 1', '"has" is not one of eq, ne, gt, ge, lt, le'],
			'null'               => ['a eq null', 'comparing with null is not supported'],
			'unquoted word'      => ['a eq hello', '"hello" is not a value'],
			'unclosed string'    => ["a eq 'open", 'a quoted value is not closed'],
			'missing bracket'    => ['(a eq 1', 'ended where ")" was expected'],
			'stray character'    => ['a eq 1 ; b', 'unexpected ";"'],
			'trailing token'     => ['a eq 1 b', 'unexpected "b"'],
			'ends early'         => ['a eq', 'ended where a value was expected'],
			'not a name'         => ["'a' eq 1", "expected a property name, got \"a\""],
			'bracket not closed' => ['(a eq 1 , b', 'missing ")"'],
		];
	}//end refusals()

	/**
	 * Each malformed or unsupported filter is refused with a `$filter:` message that names the cause.
	 *
	 * @param string $filter  The filter.
	 * @param string $message The part of the message that names the cause.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testRefusesWithAMessageNamingTheCause(string $filter, string $message): void {
		try {
			(new ODataFilterParser())->comparisons(filter: $filter);
			self::fail(message: 'Expected a refusal of: '.$filter);
		} catch (InvalidArgumentException $error) {
			self::assertStringStartsWith(prefix: '$filter: ', string: $error->getMessage());
			self::assertStringContainsString(needle: $message, haystack: $error->getMessage());
		}
	}//end testRefusesWithAMessageNamingTheCause()
}//end class
