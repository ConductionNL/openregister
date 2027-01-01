<?php

/**
 * Tests of the RDF term value: IRI or literal, its language, datatype and Turtle form.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql;

use OCA\OpenRegister\Service\Sparql\RdfTerm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An RDF term is an IRI (type `@id`), a language-tagged literal (type `@<lang>`) or a datatyped literal.
 */
#[CoversClass(RdfTerm::class)]
final class RdfTermTest extends TestCase {

	/**
	 * Only the `@id` type is an IRI.
	 *
	 * @return void
	 */
	public function testOnlyTheIdTypeIsAnIri(): void {
		$this->assertTrue(condition: (new RdfTerm(value: 'https://example.org/a', type: RdfTerm::IRI))->isIri());
		$this->assertFalse(condition: (new RdfTerm(value: 'x', type: '@nl'))->isIri());
		$this->assertFalse(condition: (new RdfTerm(value: 'x', type: RdfTerm::XSD . 'string'))->isIri());
	}//end testOnlyTheIdTypeIsAnIri()

	/**
	 * A literal typed `@<lang>` has that language; an IRI and a datatyped literal have none.
	 *
	 * @return void
	 */
	public function testLanguageComesFromTheAtType(): void {
		$this->assertSame(expected: 'nl', actual: (new RdfTerm(value: 'huis', type: '@nl'))->lang());
		$this->assertSame(expected: 'en-GB', actual: (new RdfTerm(value: 'house', type: '@en-GB'))->lang());
		$this->assertNull(actual: (new RdfTerm(value: 'a', type: RdfTerm::IRI))->lang());
		$this->assertNull(actual: (new RdfTerm(value: '1', type: RdfTerm::XSD . 'integer'))->lang());
	}//end testLanguageComesFromTheAtType()

	/**
	 * An IRI has no datatype, a language literal is an rdf:langString and any other literal keeps its type.
	 *
	 * @return void
	 */
	public function testDatatypeOfEachKindOfTerm(): void {
		$this->assertNull(actual: (new RdfTerm(value: 'https://example.org/a', type: RdfTerm::IRI))->datatype());
		$this->assertSame(expected: RdfTerm::RDF_LANG_STRING, actual: (new RdfTerm(value: 'huis', type: '@nl'))->datatype());
		$this->assertSame(expected: RdfTerm::XSD . 'integer', actual: (new RdfTerm(value: '7', type: RdfTerm::XSD . 'integer'))->datatype());
	}//end testDatatypeOfEachKindOfTerm()

	/**
	 * The Turtle form of each kind of term.
	 *
	 * @param string $value    The term value.
	 * @param string $type     The term type.
	 * @param string $expected The Turtle form.
	 *
	 * @return void
	 */
	#[DataProvider('turtleForms')]
	public function testTurtleForm(string $value, string $type, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new RdfTerm(value: $value, type: $type))->toTurtle());
	}//end testTurtleForm()

	/**
	 * Terms and their Turtle forms.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function turtleForms(): array {
		return [
			'an IRI in angle brackets'            => ['https://example.org/a', RdfTerm::IRI, '<https://example.org/a>'],
			'a language literal keeps its tag'    => ['huis', '@nl', '"huis"@nl'],
			'an xsd literal uses the xsd prefix'  => ['7', RdfTerm::XSD . 'integer', '"7"^^xsd:integer'],
			'another datatype stays a full IRI'   => ['x', 'https://example.org/dt', '"x"^^<https://example.org/dt>'],
			'quotes and backslashes are escaped'  => ['say "hi" \\ bye', RdfTerm::XSD . 'string', '"say \\"hi\\" \\\\ bye"^^xsd:string'],
			'newline, return and tab are escaped' => ["a\nb\rc\td", '@en', '"a\\nb\\rc\\td"@en'],
		];
	}//end turtleForms()
}//end class
