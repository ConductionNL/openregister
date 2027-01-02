<?php

/**
 * ExactDecimalDraft07: draft 07 with the exact multipleOf parser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Object\ExactDecimalDraft07;
use OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser;
use Opis\JsonSchema\Parsers\Drafts\Draft07;
use Opis\JsonSchema\Parsers\Keywords\MultipleOfKeywordParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExactDecimalDraft07::class)]
final class ExactDecimalDraft07Test extends TestCase {

	public function testItIsDraft07(): void {
		$this->assertInstanceOf(expected: Draft07::class, actual: new ExactDecimalDraft07());
	}//end testItIsDraft07()

	public function testTheMultipleOfParserIsTheExactOne(): void {
		$parsers = $this->parsers();

		$exact = array_filter($parsers, static fn ($parser): bool => $parser instanceof ExactMultipleOfKeywordParser);
		$this->assertCount(expectedCount: 1, haystack: $exact);
		$plain = array_filter($parsers, static fn ($parser): bool => $parser::class === MultipleOfKeywordParser::class);
		$this->assertCount(expectedCount: 0, haystack: $plain);
	}//end testTheMultipleOfParserIsTheExactOne()

	public function testTheOtherDraftKeywordsAreKept(): void {
		$stock = (new \ReflectionMethod(Draft07::class, 'getKeywordParsers'))->invoke(new Draft07());

		$this->assertCount(expectedCount: count($stock), haystack: $this->parsers());
	}//end testTheOtherDraftKeywordsAreKept()

	/**
	 * The keyword parsers of the draft.
	 *
	 * @return array<array-key, mixed>
	 */
	private function parsers(): array {
		return (new \ReflectionMethod(ExactDecimalDraft07::class, 'getKeywordParsers'))->invoke(new ExactDecimalDraft07());
	}//end parsers()
}//end class
