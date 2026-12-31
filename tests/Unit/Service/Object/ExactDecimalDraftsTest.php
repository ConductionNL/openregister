<?php

declare(strict_types=1);

/**
 * ExactDecimalSchemaParser and its four drafts, unit tests
 *
 * Every JSON Schema draft opis supports must check multipleOf on exact
 * decimals, whichever draft a schema declares in `$schema`. Opis' own parser
 * refuses 1234.56 as a multiple of 0.01, so a schema of each draft that
 * accepts it proves the exact parser is in that draft.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ExactDecimalDraft06;
use OCA\OpenRegister\Service\Object\ExactDecimalDraft07;
use OCA\OpenRegister\Service\Object\ExactDecimalDraft201909;
use OCA\OpenRegister\Service\Object\ExactDecimalDraft202012;
use OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser;
use OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser;
use Opis\JsonSchema\Parsers\Keywords\MultipleOfKeywordParser;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests that every draft of the exact-decimal parser checks multipleOf exactly.
 */
class ExactDecimalDraftsTest extends TestCase {

	/**
	 * Each draft version, the `$schema` URI that selects it, and the class that should serve it.
	 *
	 * @return array<string, array{0: string, 1: string, 2: class-string}>
	 */
	public static function drafts(): array {
		return [
			'draft 06' => ['06', 'http://json-schema.org/draft-06/schema#', ExactDecimalDraft06::class],
			'draft 07' => ['07', 'http://json-schema.org/draft-07/schema#', ExactDecimalDraft07::class],
			'draft 2019-09' => ['2019-09', 'https://json-schema.org/draft/2019-09/schema', ExactDecimalDraft201909::class],
			'draft 2020-12' => ['2020-12', 'https://json-schema.org/draft/2020-12/schema', ExactDecimalDraft202012::class],
		];
	}//end drafts()

	/**
	 * The parser serves each version with its exact-decimal draft.
	 *
	 * @param string       $version The draft version.
	 * @param string       $uri     The `$schema` URI (unused here).
	 * @param class-string $class   The expected draft class.
	 *
	 * @return void
	 */
	#[DataProvider('drafts')]
	public function testTheParserServesTheExactDraft(string $version, string $uri, string $class): void {
		unset($uri);
		$drafts = (new ReflectionMethod(ExactDecimalSchemaParser::class, 'getDrafts'))
			->invoke(new ExactDecimalSchemaParser(), null);

		self::assertSame(['06', '07', '2019-09', '2020-12'], array_keys($drafts));
		self::assertInstanceOf($class, $drafts[$version]);
	}//end testTheParserServesTheExactDraft()

	/**
	 * Each draft swaps opis' multipleOf parser for the exact one.
	 *
	 * @param string       $version The draft version (unused here).
	 * @param string       $uri     The `$schema` URI (unused here).
	 * @param class-string $class   The draft class.
	 *
	 * @return void
	 */
	#[DataProvider('drafts')]
	public function testEachDraftCarriesTheExactKeywordParser(string $version, string $uri, string $class): void {
		unset($version, $uri);
		$parsers = (new ReflectionMethod($class, 'getKeywordParsers'))->invoke(new $class());
		$kinds = array_map(static fn (object $parser): string => $parser::class, $parsers);

		self::assertContains(ExactMultipleOfKeywordParser::class, $kinds);
		self::assertNotContains(MultipleOfKeywordParser::class, $kinds);
	}//end testEachDraftCarriesTheExactKeywordParser()

	/**
	 * A schema declaring each draft judges multipleOf exactly: cents pass, half a cent does not.
	 *
	 * @param string       $version The draft version (unused here).
	 * @param string       $uri     The `$schema` URI that selects the draft.
	 * @param class-string $class   The draft class (unused here).
	 *
	 * @return void
	 */
	#[DataProvider('drafts')]
	public function testASchemaOfEachDraftJudgesMultiplesExactly(string $version, string $uri, string $class): void {
		unset($version, $class);
		$validator = new Validator();
		$validator->setParser(new ExactDecimalSchemaParser());
		$schema = json_decode((string) json_encode(['$schema' => $uri, 'type' => 'number', 'multipleOf' => 0.01]));

		self::assertTrue($validator->validate(1234.56, $schema)->isValid());
		self::assertFalse($validator->validate(1234.565, $schema)->isValid());
	}//end testASchemaOfEachDraftJudgesMultiplesExactly()
}//end class
