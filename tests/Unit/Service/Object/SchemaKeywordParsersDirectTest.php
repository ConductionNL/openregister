<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ExactMultipleOfKeyword;
use OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser;
use OCA\OpenRegister\Service\Object\ExactMultipleOfParsers;
use OCA\OpenRegister\Service\Object\RefLoopGuard;
use OCA\OpenRegister\Service\Object\RefLoopGuardParser;
use Opis\JsonSchema\Info\SchemaInfo;
use Opis\JsonSchema\Parsers\SchemaParser;
use PHPUnit\Framework\TestCase;

/**
 * The two opis parser overrides' parse() called directly, without a validator around them:
 * ExactMultipleOfKeywordParser answers the exact-decimal keyword for multipleOf (and
 * nothing without it); RefLoopGuardParser answers a guard only where its keyword is present.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class SchemaKeywordParsersDirectTest extends TestCase {

	private static function info(array $schema): SchemaInfo {
		return new SchemaInfo(json_decode((string)json_encode($schema)), null);
	}//end info()

	public function testMultipleOfParsesToTheExactKeyword(): void {
		$keyword = (new ExactMultipleOfKeywordParser('multipleOf'))->parse(self::info(['multipleOf' => 0.01]), new SchemaParser(), new \stdClass());

		$this->assertInstanceOf(ExactMultipleOfKeyword::class, $keyword);
	}//end testMultipleOfParsesToTheExactKeyword()

	public function testNoMultipleOfParsesToNothing(): void {
		$this->assertNull((new ExactMultipleOfKeywordParser('multipleOf'))->parse(self::info(['type' => 'number']), new SchemaParser(), new \stdClass()));
	}//end testNoMultipleOfParsesToNothing()

	public function testSwapIntoReplacesOnlyTheMultipleOfParser(): void {
		$other = new RefLoopGuardParser('$ref');
		$swapped = ExactMultipleOfParsers::swapInto([$other, new \Opis\JsonSchema\Parsers\Keywords\MultipleOfKeywordParser('multipleOf')]);

		$this->assertSame($other, $swapped[0]);
		$this->assertInstanceOf(ExactMultipleOfKeywordParser::class, $swapped[1]);
	}//end testSwapIntoReplacesOnlyTheMultipleOfParser()

	public function testARefParsesToALoopGuard(): void {
		$guard = new RefLoopGuardParser('$ref');
		$this->assertInstanceOf(RefLoopGuard::class, $guard->parse(self::info(['$ref' => '#/definitions/a']), $guard->schemaParser(), new \stdClass()));
	}//end testARefParsesToALoopGuard()

	public function testASchemaWithoutTheKeywordGetsNoGuard(): void {
		$guard = new RefLoopGuardParser('$ref');
		$this->assertNull($guard->parse(self::info(['$dynamicRef' => '#a', 'type' => 'object']), $guard->schemaParser(), new \stdClass()));
		$this->assertInstanceOf(RefLoopGuard::class, (new RefLoopGuardParser('$dynamicRef'))->parse(self::info(['$dynamicRef' => '#a']), $guard->schemaParser(), new \stdClass()));
	}//end testASchemaWithoutTheKeywordGetsNoGuard()
}//end class
