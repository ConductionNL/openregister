<?php

/**
 * Direct tests for PublicFormDefinition::fieldsFromSchema.
 *
 * The fields a visitor fills in on a public form, derived from the write's
 * schema: in property order, with label, type and required flag; internal
 * (`_`) and read-only properties and types a visitor cannot fill in are left
 * out, and a string with options becomes an enum field.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\PublicFormDefinition;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversMethod(\OCA\OpenRegister\Service\Form\PublicFormDefinition::class, 'fieldsFromSchema')]
#[UsesClass(\OCA\OpenRegister\Service\Form\PublicFormDefinition::class)]
final class PublicFormDefinitionFieldsFromSchemaTest extends TestCase {

	/**
	 * Each fillable property becomes a field, in order, with its label, type and required flag.
	 *
	 * @return void
	 */
	public function testEachFillablePropertyBecomesAField(): void {
		$fields = PublicFormDefinition::fieldsFromSchema([
			'properties' => [
				'naam'       => ['type' => 'string', 'title' => 'Je naam', 'description' => 'Voor- en achternaam'],
				'leeftijd'   => ['type' => 'integer'],
				'bedrag'     => ['type' => 'number', 'title' => 'Bedrag'],
				'akkoord'    => ['type' => 'boolean', 'title' => 'Akkoord', 'description' => ''],
				'opmerking'  => [],
			],
			'required'   => ['naam', 'akkoord'],
		]);

		$this->assertSame(
			[
				['key' => 'naam', 'label' => 'Je naam', 'type' => 'string', 'description' => 'Voor- en achternaam', 'required' => true],
				['key' => 'leeftijd', 'label' => 'leeftijd', 'type' => 'number', 'required' => false],
				['key' => 'bedrag', 'label' => 'Bedrag', 'type' => 'number', 'required' => false],
				['key' => 'akkoord', 'label' => 'Akkoord', 'type' => 'boolean', 'required' => true],
				['key' => 'opmerking', 'label' => 'opmerking', 'type' => 'string', 'required' => false],
			],
			$fields
		);
	}//end testEachFillablePropertyBecomesAField()

	/**
	 * Internal, read-only, non-array and unfillable properties are left out.
	 *
	 * @return void
	 */
	public function testPropertiesAVisitorCannotFillAreLeftOut(): void {
		$fields = PublicFormDefinition::fieldsFromSchema([
			'properties' => [
				'_status'    => ['type' => 'string'],
				'kenmerk'    => ['type' => 'string', 'readOnly' => true],
				'bijlagen'   => ['type' => 'array'],
				'adres'      => ['type' => 'object'],
				'kapot'      => 'string',
				'onderwerp'  => ['type' => 'string', 'readOnly' => false],
			],
			'required'   => ['_status', 'kenmerk', 'onderwerp'],
		]);

		$this->assertSame([['key' => 'onderwerp', 'label' => 'onderwerp', 'type' => 'string', 'required' => true]], $fields);
	}//end testPropertiesAVisitorCannotFillAreLeftOut()

	/**
	 * A string with options becomes an enum field listing them; an empty option list does not.
	 *
	 * @return void
	 */
	public function testAStringWithOptionsBecomesAnEnum(): void {
		$fields = PublicFormDefinition::fieldsFromSchema([
			'properties' => [
				'kanaal' => ['type' => 'string', 'enum' => ['b' => 'balie', 'm' => 'mail']],
				'vrij'   => ['type' => 'string', 'enum' => []],
				'getal'  => ['type' => 'integer', 'enum' => [1, 2]],
			],
			'required'   => [],
		]);

		$this->assertSame('enum', $fields[0]['type']);
		$this->assertSame(['balie', 'mail'], $fields[0]['enum']);
		$this->assertSame('string', $fields[1]['type']);
		$this->assertArrayNotHasKey('enum', $fields[1]);
		$this->assertSame('number', $fields[2]['type']);
		$this->assertArrayNotHasKey('enum', $fields[2]);
	}//end testAStringWithOptionsBecomesAnEnum()

	/**
	 * Numeric property names stay strings, and required is matched strictly.
	 *
	 * @return void
	 */
	public function testNumericKeysStayStringsAndRequiredMatchesStrictly(): void {
		$fields = PublicFormDefinition::fieldsFromSchema(['properties' => [12 => ['type' => 'string']], 'required' => [12]]);

		$this->assertSame('12', $fields[0]['key']);
		$this->assertFalse($fields[0]['required']);
	}//end testNumericKeysStayStringsAndRequiredMatchesStrictly()

	/**
	 * A schema without properties has no fields.
	 *
	 * @return void
	 */
	public function testNoPropertiesNoFields(): void {
		$this->assertSame([], PublicFormDefinition::fieldsFromSchema(['properties' => [], 'required' => ['naam']]));
	}//end testNoPropertiesNoFields()
}//end class
