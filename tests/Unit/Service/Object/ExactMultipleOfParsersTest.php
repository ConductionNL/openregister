<?php

/**
 * Unit tests for the multipleOf parser swap.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-validation/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser;
use OCA\OpenRegister\Service\Object\ExactMultipleOfParsers;
use Opis\JsonSchema\Parsers\Keywords\MultipleOfKeywordParser;
use PHPUnit\Framework\TestCase;

/**
 * The exact parser takes the place of opis's multipleOf parser and of nothing else.
 */
final class ExactMultipleOfParsersTest extends TestCase {

	/**
	 * Opis's parser is replaced in its position; other entries are left alone.
	 *
	 * @return void
	 */
	public function testTheMultipleOfParserIsReplacedInPlace(): void {
		$other = new \stdClass();

		$swapped = ExactMultipleOfParsers::swapInto(['first' => $other, 7 => new MultipleOfKeywordParser('multipleOf')]);

		$this->assertSame($other, $swapped['first']);
		$this->assertInstanceOf(ExactMultipleOfKeywordParser::class, $swapped[7]);
		$this->assertSame(['first', 7], array_keys($swapped));
	}//end testTheMultipleOfParserIsReplacedInPlace()

	/**
	 * A list without the opis parser comes back unchanged.
	 *
	 * @return void
	 */
	public function testAListWithoutTheParserIsUnchanged(): void {
		$parsers = [new \stdClass(), 'text'];

		$this->assertSame($parsers, ExactMultipleOfParsers::swapInto($parsers));
		$this->assertSame([], ExactMultipleOfParsers::swapInto([]));
	}//end testAListWithoutTheParserIsUnchanged()
}//end class
