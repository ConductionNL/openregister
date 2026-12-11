<?php

/**
 * Tests for ExactMultipleOfKeywordParser and the drafts of ExactDecimalSchemaParser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser;
use OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser;
use OCA\OpenRegister\Service\Object\ExactMultipleOfParsers;
use Opis\JsonSchema\Parsers\Keywords\MinimumKeywordParser;
use Opis\JsonSchema\Parsers\Keywords\MultipleOfKeywordParser;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The swap replaces only opis' multipleOf parser, and every draft the schema parser
 * offers validates cents exactly.
 */
class ExactMultipleOfKeywordParserTest extends TestCase {
	/**
	 * The multipleOf parser is replaced in place; other parsers and their keys stay.
	 *
	 * @return void
	 */
	public function testSwapIntoReplacesOnlyTheMultipleOfParser(): void {
		$minimum = new MinimumKeywordParser(keyword: 'minimum');
		$parsers = ['a' => $minimum, 'b' => new MultipleOfKeywordParser(keyword: 'multipleOf'), 'c' => 'not a parser'];

		$swapped = ExactMultipleOfParsers::swapInto(parsers: $parsers);

		$this->assertSame(['a', 'b', 'c'], array_keys($swapped));
		$this->assertSame($minimum, $swapped['a']);
		$this->assertInstanceOf(ExactMultipleOfKeywordParser::class, $swapped['b']);
		$this->assertSame('not a parser', $swapped['c']);
	}//end testSwapIntoReplacesOnlyTheMultipleOfParser()

	/**
	 * A list without a multipleOf parser comes back unchanged.
	 *
	 * @return void
	 */
	public function testSwapIntoLeavesAListWithoutMultipleOfAlone(): void {
		$minimum = new MinimumKeywordParser(keyword: 'minimum');

		$this->assertSame([$minimum], ExactMultipleOfParsers::swapInto(parsers: [$minimum]));
	}//end testSwapIntoLeavesAListWithoutMultipleOfAlone()

	/**
	 * The drafts the parser offers.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function drafts(): array {
		return [
			'draft 06' => ['http://json-schema.org/draft-06/schema#'],
			'draft 07' => ['http://json-schema.org/draft-07/schema#'],
			'draft 2019-09' => ['https://json-schema.org/draft/2019-09/schema'],
			'draft 2020-12' => ['https://json-schema.org/draft/2020-12/schema'],
		];
	}//end drafts()

	/**
	 * In every draft an amount in cents passes multipleOf 0.01 and half a cent does not.
	 *
	 * @param string $draft The $schema URI.
	 *
	 * @return void
	 */
	#[DataProvider('drafts')]
	public function testEveryDraftChecksCentsExactly(string $draft): void {
		$validator = new Validator();
		$validator->setParser(new ExactDecimalSchemaParser());
		$schema = json_decode(json_encode(['$schema' => $draft, 'type' => 'number', 'multipleOf' => 0.01]));

		$this->assertTrue($validator->validate(1234.56, $schema)->isValid(), 'cents');
		$this->assertFalse($validator->validate(1234.565, $schema)->isValid(), 'half a cent');
	}//end testEveryDraftChecksCentsExactly()
}//end class
