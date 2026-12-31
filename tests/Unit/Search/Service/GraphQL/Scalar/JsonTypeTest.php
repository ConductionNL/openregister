<?php

/**
 * Unit tests for the JSON scalar's literal parsing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL\Scalar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL\Scalar;

use GraphQL\Language\Parser;
use OCA\OpenRegister\Search\Service\GraphQL\Scalar\JsonType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An inline JSON literal in a query becomes the PHP value it spells.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\Scalar\JsonType::class)]
class JsonTypeTest extends TestCase {

	/**
	 * Parse a GraphQL value literal with the JSON scalar.
	 *
	 * @param string $literal The literal as written in a query.
	 *
	 * @return mixed The parsed value.
	 */
	private function literal(string $literal): mixed {
		return (new JsonType())->parseLiteral(Parser::parseValue($literal));
	}

	public function testScalarsKeepTheirType(): void {
		$this->assertSame('text', $this->literal('"text"'));
		$this->assertSame(42, $this->literal('42'));
		$this->assertSame(1.5, $this->literal('1.5'));
		$this->assertTrue($this->literal('true'));
		$this->assertFalse($this->literal('false'));
	}

	public function testNullAndAnEnumWordGiveNull(): void {
		$this->assertNull($this->literal('null'));
		$this->assertNull($this->literal('SOME_ENUM'));
	}

	public function testAnObjectBecomesAnArrayKeyedByFieldName(): void {
		$this->assertSame(['a' => 1, 'b' => 'two'], $this->literal('{a: 1, b: "two"}'));
	}

	public function testAListKeepsItsOrderAndMixedTypes(): void {
		$this->assertSame([1, 'x', 2.5, true, null], $this->literal('[1, "x", 2.5, true, null]'));
	}

	public function testNestedObjectsAndListsAreParsedAllTheWayDown(): void {
		$this->assertSame(
			['filter' => ['status' => ['open', 'closed'], 'limit' => 10], 'tags' => [['id' => 1]]],
			$this->literal('{filter: {status: ["open", "closed"], limit: 10}, tags: [{id: 1}]}')
		);
	}
}//end class
