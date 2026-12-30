<?php

declare(strict_types=1);

/**
 * StoredLanguageMapDecoder Unit Tests.
 *
 * A language map stored as JSON text, or nested one level per save, decodes back to the map;
 * anything that is not a language map is left unchanged. The read of a map along a language chain.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\StoredLanguageMapDecoder;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StoredLanguageMapDecoder.
 */
class StoredLanguageMapDecoderTest extends TestCase {

	/**
	 * A language map stored as JSON text decodes to the map, leading whitespace allowed.
	 *
	 * @return void
	 */
	public function testJsonTextDecodes(): void {
		$decoder = new StoredLanguageMapDecoder();

		$this->assertSame(['nl' => 'Huis', 'en' => 'House'], $decoder->decode('{"nl":"Huis","en":"House"}'));
		$this->assertSame(['en-GB' => 'Colour'], $decoder->decode("  {\"en-GB\":\"Colour\"}"));
	}//end testJsonTextDecodes()

	/**
	 * A map nested one level per save, as JSON text inside the map, heals back to the inner map.
	 *
	 * @return void
	 */
	public function testNestedSavesHeal(): void {
		$decoder = new StoredLanguageMapDecoder();

		$this->assertSame(['nl' => 'X'], $decoder->decode(['nl' => '{"nl":"X"}']));
		$this->assertSame(['nl' => 'X'], $decoder->decode(['nl' => '{"nl":"{\"nl\":\"X\"}"}']));
		$this->assertSame(['nl' => 'X'], $decoder->decode('{"nl":"{\"nl\":\"X\"}"}'));
	}//end testNestedSavesHeal()

	/**
	 * Text that is not a language map, and maps that are not language keyed, stay as they are.
	 *
	 * @return void
	 */
	public function testOtherValuesStayUnchanged(): void {
		$decoder = new StoredLanguageMapDecoder();

		$this->assertSame('plain text', $decoder->decode('plain text'));
		$this->assertSame('{"street":"Main"}', $decoder->decode('{"street":"Main"}'));
		$this->assertSame('{}', $decoder->decode('{}'));
		$this->assertSame('{broken', $decoder->decode('{broken'));
		$this->assertSame(42, $decoder->decode(42));
		$this->assertNull($decoder->decode(null));
		$this->assertSame(['street' => '{"nl":"X"}'], $decoder->decode(['street' => '{"nl":"X"}']));
	}//end testOtherValuesStayUnchanged()

	/**
	 * A map with more than one language is not unwrapped, even when a value is a map's JSON text.
	 *
	 * @return void
	 */
	public function testMultiLanguageMapIsNotUnwrapped(): void {
		$map = ['nl' => '{"nl":"X"}', 'en' => 'Y'];

		$this->assertSame($map, (new StoredLanguageMapDecoder())->decode($map));
	}//end testMultiLanguageMapIsNotUnwrapped()

	/**
	 * A one-language map whose value is plain text stays as it is.
	 *
	 * @return void
	 */
	public function testSingleLanguageTextStays(): void {
		$this->assertSame(['nl' => 'Huis'], (new StoredLanguageMapDecoder())->decode(['nl' => 'Huis']));
	}//end testSingleLanguageTextStays()

	/**
	 * The read takes the first language of the chain the map has, else the map's first value.
	 *
	 * @return void
	 */
	public function testReadFollowsTheChain(): void {
		$decoder = new StoredLanguageMapDecoder();
		$map     = ['nl' => 'Huis', 'en' => 'House'];

		$this->assertSame('House', $decoder->read($map, ['de', 'en', 'nl']));
		$this->assertSame('Huis', $decoder->read($map, ['fr']));
	}//end testReadFollowsTheChain()

	/**
	 * An empty chain or an empty map reads as null.
	 *
	 * @return void
	 */
	public function testReadWithNothingIsNull(): void {
		$decoder = new StoredLanguageMapDecoder();

		$this->assertNull($decoder->read(['nl' => 'Huis'], []));
		$this->assertNull($decoder->read([], ['nl']));
	}//end testReadWithNothingIsNull()
}//end class
