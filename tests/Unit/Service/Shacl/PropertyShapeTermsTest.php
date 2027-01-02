<?php

/**
 * PropertyShapeTerms: one JSON Schema property to the constraints of its SHACL property shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Service\JsonLd\JsonLdRelationProperties;
use OCA\OpenRegister\Service\Shacl\PropertyShapeInput;
use OCA\OpenRegister\Service\Shacl\PropertyShapeTerms;
use OCA\OpenRegister\Service\Shacl\ShapeTermSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyShapeTerms::class)]
#[CoversClass(PropertyShapeInput::class)]
#[CoversClass(ShapeTermSet::class)]
#[UsesClass(JsonLdRelationProperties::class)]
final class PropertyShapeTermsTest extends TestCase {
	private const SH = 'http://www.w3.org/ns/shacl#';

	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * @param array<string, mixed> $property
	 *
	 * @return array{constraints: array<string, list<mixed>>, notExpressed: list<string>}
	 */
	private static function terms(array $property, bool $required=false, ?string $relationClass=null): array {
		return (new PropertyShapeTerms())->of(
			input: new PropertyShapeInput(property: $property, required: $required, relationClass: $relationClass)
		);
	}//end terms()

	public function testARequiredBoundedStringIsOneStringOfAtMostHundredCharacters(): void {
		$terms = self::terms(property: ['type' => 'string', 'maxLength' => 100], required: true);

		self::assertSame(
			expected: [
				self::SH.'minCount' => [1],
				self::SH.'maxCount' => [1],
				self::SH.'datatype' => [self::XSD.'string'],
				self::SH.'maxLength' => [100],
			],
			actual: $terms['constraints']
		);
		self::assertSame(expected: [], actual: $terms['notExpressed']);
	}//end testARequiredBoundedStringIsOneStringOfAtMostHundredCharacters()

	public function testAnOptionalScalarHasNoMinCount(): void {
		$constraints = self::terms(property: ['type' => 'integer'])['constraints'];

		self::assertArrayNotHasKey(key: self::SH.'minCount', array: $constraints);
		self::assertSame(expected: [1], actual: $constraints[self::SH.'maxCount']);
		self::assertSame(expected: [self::XSD.'integer'], actual: $constraints[self::SH.'datatype']);
	}//end testAnOptionalScalarHasNoMinCount()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function datatypes(): array {
		return [
			'date'      => [['type' => 'string', 'format' => 'date'], 'date'],
			'date-time' => [['type' => 'string', 'format' => 'date-time'], 'dateTime'],
			'time'      => [['type' => 'string', 'format' => 'time'], 'time'],
			'duration'  => [['type' => 'string', 'format' => 'duration'], 'duration'],
			'number'    => [['type' => 'number'], 'decimal'],
			'boolean'   => [['type' => 'boolean'], 'boolean'],
		];
	}//end datatypes()

	/**
	 * @param array<string, mixed> $property
	 */
	#[DataProvider('datatypes')]
	public function testTypeAndFormatGiveTheXsdDatatype(array $property, string $datatype): void {
		$terms = self::terms(property: $property);

		self::assertSame(expected: [self::XSD.$datatype], actual: $terms['constraints'][self::SH.'datatype']);
		self::assertSame(expected: [], actual: $terms['notExpressed']);
	}//end testTypeAndFormatGiveTheXsdDatatype()

	public function testAUriIsAnIriNodeWithoutADatatype(): void {
		$constraints = self::terms(property: ['type' => 'string', 'format' => 'uri'])['constraints'];

		self::assertSame(expected: [self::SH.'IRI'], actual: $constraints[self::SH.'nodeKind']);
		self::assertArrayNotHasKey(key: self::SH.'datatype', array: $constraints);
	}//end testAUriIsAnIriNodeWithoutADatatype()

	public function testAnEmailKeepsItsPatternAndListsItsFormatAsNotExpressed(): void {
		$terms = self::terms(property: ['type' => 'string', 'format' => 'email', 'pattern' => '^[^@]+@[^@]+$']);

		self::assertSame(expected: ['^[^@]+@[^@]+$'], actual: $terms['constraints'][self::SH.'pattern']);
		self::assertSame(expected: [self::XSD.'string'], actual: $terms['constraints'][self::SH.'datatype']);
		self::assertSame(expected: ['format: email (no SHACL datatype)'], actual: $terms['notExpressed']);
	}//end testAnEmailKeepsItsPatternAndListsItsFormatAsNotExpressed()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function pcreOnlyPatterns(): array {
		return [
			'lookahead'       => ['^(?=.*\d).+$'],
			'non-capturing'   => ['^(?:ab)+$'],
			'inline flag'     => ['(?i)^abc$'],
			'back-reference'  => ['^(a)\1$'],
			'string anchor'   => ['\Aabc\z'],
			'possessive'      => ['^a++$'],
		];
	}//end pcreOnlyPatterns()

	#[DataProvider('pcreOnlyPatterns')]
	public function testAPatternWithoutAnXPathFormIsNotExpressed(string $pattern): void {
		$terms = self::terms(property: ['type' => 'string', 'pattern' => $pattern]);

		self::assertArrayNotHasKey(key: self::SH.'pattern', array: $terms['constraints']);
		self::assertSame(expected: ['pattern: '.$pattern.' (PCRE syntax without an XPath form)'], actual: $terms['notExpressed']);
	}//end testAPatternWithoutAnXPathFormIsNotExpressed()

	public function testAnArrayCountsItsItemsAndTypesThem(): void {
		$constraints = self::terms(property: ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 5])['constraints'];

		self::assertSame(expected: [5], actual: $constraints[self::SH.'maxCount']);
		self::assertArrayNotHasKey(key: self::SH.'minCount', array: $constraints);
		self::assertSame(expected: [self::XSD.'string'], actual: $constraints[self::SH.'datatype']);
	}//end testAnArrayCountsItsItemsAndTypesThem()

	public function testARequiredArrayNeedsAtLeastOneItemOrItsMinItems(): void {
		self::assertSame(expected: [1], actual: self::terms(property: ['type' => 'array'], required: true)['constraints'][self::SH.'minCount']);
		self::assertSame(expected: [3], actual: self::terms(property: ['type' => 'array', 'minItems' => 3], required: true)['constraints'][self::SH.'minCount']);
		self::assertArrayNotHasKey(key: self::SH.'maxCount', array: self::terms(property: ['type' => 'array'])['constraints']);
	}//end testARequiredArrayNeedsAtLeastOneItemOrItsMinItems()

	public function testEnumAndNumericBoundsMapToTheirShaclTerms(): void {
		$constraints = self::terms(
			property: ['type' => 'number', 'enum' => [1, 2.5], 'minimum' => 0, 'exclusiveMaximum' => 10.5]
		)['constraints'];

		self::assertSame(expected: [[1, 2.5]], actual: $constraints[self::SH.'in']);
		self::assertSame(expected: [0], actual: $constraints[self::SH.'minInclusive']);
		self::assertSame(expected: [10.5], actual: $constraints[self::SH.'maxExclusive']);
		self::assertArrayNotHasKey(key: self::SH.'maxInclusive', array: $constraints);
	}//end testEnumAndNumericBoundsMapToTheirShaclTerms()

	public function testAnEnumWithANonScalarMemberHasNoShInAndIsNotExpressed(): void {
		$terms = self::terms(property: ['type' => 'string', 'enum' => ['a', ['nested' => true], null]]);

		self::assertArrayNotHasKey(key: self::SH.'in', array: $terms['constraints']);
		self::assertSame(expected: ['enum: a member that is not a string, number or boolean'], actual: $terms['notExpressed']);
	}//end testAnEnumWithANonScalarMemberHasNoShInAndIsNotExpressed()

	public function testARelationIsAnIriOfTheTargetClass(): void {
		$terms = self::terms(
			property: ['type' => 'string', 'format' => 'uuid', '$ref' => 'adres'],
			relationClass: 'https://data.example/def/Adres'
		);

		self::assertSame(
			expected: [
				self::SH.'maxCount' => [1],
				self::SH.'nodeKind' => [self::SH.'IRI'],
				self::SH.'class'    => ['https://data.example/def/Adres'],
			],
			actual: $terms['constraints']
		);
		self::assertSame(expected: [], actual: $terms['notExpressed'], message: 'a relation\'s uuid format is no gap');
	}//end testARelationIsAnIriOfTheTargetClass()

	public function testARelationWithoutAKnownClassIsStillAnIri(): void {
		$constraints = self::terms(property: ['type' => 'array', 'items' => ['type' => 'object', 'objectConfiguration' => []]])['constraints'];

		self::assertSame(expected: [self::SH.'nodeKind' => [self::SH.'IRI']], actual: $constraints);
	}//end testARelationWithoutAKnownClassIsStillAnIri()

	public function testATranslatablePropertyHoldsOneLangStringPerLanguage(): void {
		$constraints = self::terms(property: ['type' => 'string', 'translatable' => true, 'maxLength' => 10], required: true)['constraints'];

		self::assertSame(
			expected: [
				self::SH.'minCount'   => [1],
				self::SH.'datatype'   => ['http://www.w3.org/1999/02/22-rdf-syntax-ns#langString'],
				self::SH.'uniqueLang' => [true],
				self::SH.'maxLength'  => [10],
			],
			actual: $constraints
		);
	}//end testATranslatablePropertyHoldsOneLangStringPerLanguage()
	public function testTheInputReadsAnArraysItemsAsTheValueDefinition(): void {
		$items = new PropertyShapeInput(property: ['type' => 'array', 'items' => ['type' => 'string', 'translatable' => true]]);
		self::assertTrue($items->isArray());
		self::assertSame(['type' => 'string', 'translatable' => true], $items->value());
		self::assertTrue($items->isTranslatable());

		$bare = new PropertyShapeInput(property: ['type' => 'array', 'translatable' => true]);
		self::assertSame([], $bare->value());
		self::assertTrue($bare->isTranslatable());

		$scalar = new PropertyShapeInput(property: ['type' => 'integer'], required: true);
		self::assertFalse($scalar->isArray());
		self::assertSame(['type' => 'integer'], $scalar->value());
		self::assertFalse($scalar->isTranslatable());
		self::assertTrue($scalar->required);
		self::assertNull($scalar->relationClass);
	}//end testTheInputReadsAnArraysItemsAsTheValueDefinition()

	public function testTheTermSetReplacesRemovesAndNotes(): void {
		$terms = new ShapeTermSet();
		$terms->set(predicate: self::SH.'maxCount', values: [1]);
		$terms->set(predicate: self::SH.'maxCount', values: [3]);
		$terms->set(predicate: self::SH.'minCount', values: [1]);
		$terms->remove(predicate: self::SH.'minCount');
		$terms->note(reason: 'format: x (no SHACL datatype)');

		self::assertSame(
			['constraints' => [self::SH.'maxCount' => [3]], 'notExpressed' => ['format: x (no SHACL datatype)']],
			$terms->toArray()
		);
	}//end testTheTermSetReplacesRemovesAndNotes()
}//end class
