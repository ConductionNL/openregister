<?php

/**
 * Tests for PropertyVocabularyTables: the vocabulary's data tables as read from property-vocabulary.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\PortalPropertyPolicy;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyTables;
use OCA\OpenRegister\Service\Schemas\RequiredWhenDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyTables::class)]
class PropertyVocabularyTablesTest extends TestCase {

	/**
	 * Every type carries the four fields an editor shows, with a known conversion.
	 *
	 * @return void
	 */
	public function testEveryTypeIsDescribed(): void {
		$types = PropertyVocabularyTables::types();

		self::assertArrayHasKey('string', $types);
		self::assertArrayHasKey('calendar-range', $types);
		foreach ($types as $name => $type) {
			self::assertSame(['category', 'conversion', 'conversionNote', 'description'], array_keys($type), (string) $name);
			self::assertContains($type['conversion'], ['supported', 'conditional', 'unsupported'], (string) $name);
		}
	}//end testEveryTypeIsDescribed()

	/**
	 * The string formats are a list that starts with "no format" and holds no duplicates.
	 *
	 * @return void
	 */
	public function testStringFormatsAreAListWithoutDuplicates(): void {
		$formats = PropertyVocabularyTables::stringFormats();

		self::assertTrue(array_is_list($formats));
		self::assertSame('', $formats[0]);
		self::assertContains('nl-phone', $formats);
		self::assertSame($formats, array_values(array_unique($formats)));
	}//end testStringFormatsAreAListWithoutDuplicates()

	/**
	 * A constraint names only known types, or every type.
	 *
	 * @return void
	 */
	public function testConstraintsApplyToKnownTypes(): void {
		$known = [...array_keys(PropertyVocabularyTables::types()), '*'];
		foreach (PropertyVocabularyTables::constraints() as $key => $constraint) {
			self::assertIsBool($constraint['breaking'], (string) $key);
			foreach ($constraint['appliesTo'] as $type) {
				self::assertContains($type, $known, $key.' applies to '.$type);
			}
		}
	}//end testConstraintsApplyToKnownTypes()

	/**
	 * The two modifiers keyed by another class's constant are spelled as that constant.
	 *
	 * @return void
	 */
	public function testConstantKeyedModifiersMatchTheirConstants(): void {
		$modifiers = PropertyVocabularyTables::modifiers();

		self::assertArrayHasKey(PortalPropertyPolicy::KEY, $modifiers);
		self::assertArrayHasKey(RequiredWhenDeclaration::ANNOTATION, $modifiers);
		self::assertSame('boolean', $modifiers['indexed']['value']);
	}//end testConstantKeyedModifiersMatchTheirConstants()

	/**
	 * The four tables of keys do not overlap, and the handler's flat key list is their union.
	 *
	 * @return void
	 */
	public function testTheKeyTablesAreDisjointAndMakeTheVocabulary(): void {
		$constraints = array_map('strval', array_keys(PropertyVocabularyTables::constraints()));
		$modifiers   = array_map('strval', array_keys(PropertyVocabularyTables::modifiers()));
		$passthrough = array_map('strval', array_keys(PropertyVocabularyTables::passthrough()));

		self::assertSame([], array_values(array_intersect($constraints, $modifiers, $passthrough)));
		foreach ([...$constraints, ...$modifiers, ...$passthrough] as $key) {
			self::assertContains($key, PropertyValidatorHandler::vocabularyKeys(), $key);
		}
	}//end testTheKeyTablesAreDisjointAndMakeTheVocabulary()
}//end class
