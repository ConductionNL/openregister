<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\ExtendingFormValues;
use PHPUnit\Framework\TestCase;

/**
 * A form field that names a definition of an extending form lands as a {name, value} entry.
 *
 * @covers \OCA\OpenRegister\Service\Form\ExtendingFormValues
 */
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
}//end class
