<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\ExtendingFormValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A form field that names a definition of an extending form lands as a {name, value} entry.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\ExtendingFormValues::class)]
class ExtendingFormValuesTest extends TestCase {

	/**
	 * A case-like schema: a type property declares the values array, `properties` holds the entries.
	 *
	 * @return array<string, mixed>
	 */
	private function properties(): array {
		return [
			'title' => ['type' => 'string'],
			'caseType' => [
				'type' => 'string',
				'x-openregister-extends-form' => [
					'definitions' => ['schema' => 'propertyDefinition', 'filter' => ['caseType' => '$value']],
					'map' => ['title' => 'name'],
					'values' => ['mode' => 'array', 'arrayKey' => 'properties', 'nameKey' => 'name', 'valueKey' => 'value'],
				],
			],
			'properties' => [
				'type' => 'array',
				'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'value' => ['type' => 'string']]],
			],
		];
	}//end properties()

	/**
	 * Without a values declaration there is no reader, so nothing changes.
	 *
	 * @return void
	 */
	public function testASchemaWithoutADeclarationHasNoReader(): void {
		$this->assertNull(ExtendingFormValues::fromProperties(['title' => ['type' => 'string']]));
		$properties = $this->properties();
		$properties['caseType']['x-openregister-extends-form']['values']['arrayKey'] = 'missing';
		$this->assertNull(ExtendingFormValues::fromProperties($properties));
	}//end testASchemaWithoutADeclarationHasNoReader()

	/**
	 * Each way a values block can fall short of an array declaration yields no reader.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function unusableValues(): array {
		$declared = ['mode' => 'array', 'arrayKey' => 'properties', 'nameKey' => 'name', 'valueKey' => 'value'];
		return [
			'another mode'     => [array_merge($declared, ['mode' => 'object'])],
			'no mode'          => [array_diff_key($declared, ['mode' => true])],
			'no name key'      => [array_merge($declared, ['nameKey' => ''])],
			'no value key'     => [array_diff_key($declared, ['valueKey' => true])],
			'target not array' => [array_merge($declared, ['arrayKey' => 'title'])],
		];
	}//end unusableValues()

	/**
	 * A values block that is no usable array declaration gives no reader.
	 *
	 * @param array<string, mixed> $values The values block.
	 *
	 * @return void
	 */
	#[DataProvider('unusableValues')]
	public function testAnUnusableValuesBlockHasNoReader(array $values): void {
		$properties = $this->properties();
		$properties['caseType']['x-openregister-extends-form']['values'] = $values;
		$this->assertNull(actual: ExtendingFormValues::fromProperties(properties: $properties));
	}//end testAnUnusableValuesBlockHasNoReader()

	/**
	 * A values block that is not an object at all gives no reader.
	 *
	 * @return void
	 */
	public function testAScalarValuesBlockHasNoReader(): void {
		$properties = $this->properties();
		$properties['caseType']['x-openregister-extends-form']['values'] = 'array';
		$this->assertNull(actual: ExtendingFormValues::fromProperties(properties: $properties));
	}//end testAScalarValuesBlockHasNoReader()

	/**
	 * Only a name that is no top-level property and no reserved key is accepted.
	 *
	 * @return void
	 */
	public function testItAcceptsOnlyNamesThatAreNoProperty(): void {
		$values = ExtendingFormValues::fromProperties($this->properties());
		$this->assertTrue($values->accepts('nieuwePostcode'));
		$this->assertFalse($values->accepts('title'));
		$this->assertFalse($values->accepts('@self'));
		$this->assertFalse($values->accepts('_token'));
		$this->assertFalse($values->accepts(''));
	}//end testItAcceptsOnlyNamesThatAreNoProperty()

	/**
	 * Answers move into the array as text; an existing entry gets the new value.
	 *
	 * @return void
	 */
	public function testAnswersFoldIntoTheArrayAsText(): void {
		$values = ExtendingFormValues::fromProperties($this->properties());
		$object = $values->fold([
			'title' => 'Verhuizing',
			'caseType' => 'kvk-verhuizing',
			'properties' => [['name' => 'kvkNummer', 'value' => 'oud']],
			'kvkNummer' => '90001234',
			'nieuwHuisnummer' => 8,
			'nieuwePlaats' => 'Amersfoort',
		]);

		$this->assertSame('Verhuizing', $object['title']);
		$this->assertArrayNotHasKey('nieuwHuisnummer', $object);
		$this->assertSame(
			[
				['name' => 'kvkNummer', 'value' => '90001234'],
				['name' => 'nieuwHuisnummer', 'value' => '8'],
				['name' => 'nieuwePlaats', 'value' => 'Amersfoort'],
			],
			$object['properties']
		);
	}//end testAnswersFoldIntoTheArrayAsText()

	/**
	 * An object with only top-level answers is returned as it came.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutExtraAnswersIsUnchanged(): void {
		$values = ExtendingFormValues::fromProperties($this->properties());
		$this->assertSame(['title' => 'x'], $values->fold(['title' => 'x']));
	}//end testAnObjectWithoutExtraAnswersIsUnchanged()

	/**
	 * Booleans, lists and a null keep a readable text form; a stored array that is no list starts fresh.
	 *
	 * @return void
	 */
	public function testNonTextAnswersAreStoredAsTheirTextForm(): void {
		$values = ExtendingFormValues::fromProperties($this->properties());
		$object = $values->fold([
			'properties' => 'not a list',
			'akkoord' => true,
			'spoed' => false,
			'kamers' => ['woonkamer', 'keuken'],
			'opmerking' => null,
		]);

		$this->assertSame(
			[
				['name' => 'akkoord', 'value' => 'true'],
				['name' => 'spoed', 'value' => 'false'],
				['name' => 'kamers', 'value' => '["woonkamer","keuken"]'],
				['name' => 'opmerking', 'value' => null],
			],
			$object['properties']
		);
	}//end testNonTextAnswersAreStoredAsTheirTextForm()

	/**
	 * When the entry's value is not declared a string, the answer is stored as it came.
	 *
	 * @return void
	 */
	public function testAnUntypedValueKeepsItsOwnType(): void {
		$properties = $this->properties();
		$properties['properties']['items']['properties']['value'] = ['type' => 'integer'];
		$object = ExtendingFormValues::fromProperties($properties)->fold(['akkoord' => true, 'kamers' => 3]);

		$this->assertSame([['name' => 'akkoord', 'value' => true], ['name' => 'kamers', 'value' => 3]], $object['properties']);
	}//end testAnUntypedValueKeepsItsOwnType()
}//end class
