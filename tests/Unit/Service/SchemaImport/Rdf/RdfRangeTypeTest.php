<?php

/**
 * OpenRegister Schema Import — the range of a property, read directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfRangeType;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: mixed ranges, several classes, blank-node ranges and empty enumerations.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfRangeType
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfEnumeration
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfRangeTypeTest extends TestCase {

	private const PREFIXES = "@prefix ex: <https://example.org/v#> .\n@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n@prefix owl: <http://www.w3.org/2002/07/owl#> .\n@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n@prefix schema: <http://schema.org/> .\n";

	/**
	 * The range type of ex:p in a Turtle document.
	 *
	 * @param string $turtle The statements about ex:p.
	 *
	 * @return array<string, mixed> The range type.
	 */
	private function of(string $turtle): array {
		$graph = (new RdfDocumentParser())->parse(self::PREFIXES.$turtle);
		return (new RdfRangeType())->of($graph->resource('https://example.org/v#p'));
	}

	/**
	 * A datatype range maps through the XSD table.
	 *
	 * @return void
	 */
	public function testDatatypeRange(): void {
		$type = $this->of('ex:p rdfs:range xsd:integer .');

		$this->assertSame('integer', $type['schema']['type']);
		$this->assertNull($type['class']);
		$this->assertSame([], $type['warnings']);
	}

	/**
	 * Datatypes mixed with classes are text with a warning.
	 *
	 * @return void
	 */
	public function testMixedRangeIsTextWithAWarning(): void {
		$type = $this->of('ex:p rdfs:range xsd:integer, ex:Tree . ex:Tree a rdfs:Class .');

		$this->assertSame(['type' => 'string'], $type['schema']);
		$this->assertStringContainsString('mixes datatypes and classes', $type['warnings'][0]);
	}

	/**
	 * Several classes take the first, sorted, with a warning.
	 *
	 * @return void
	 */
	public function testSeveralClassesTakeTheFirstWithAWarning(): void {
		$type = $this->of('ex:p rdfs:range ex:B, ex:A . ex:A a rdfs:Class . ex:B a rdfs:Class .');

		$this->assertSame('https://example.org/v#A', $type['class']);
		$this->assertStringContainsString('several classes', $type['warnings'][0]);
	}

	/**
	 * A blank-node range is text with a warning and names no class.
	 *
	 * @return void
	 */
	public function testBlankNodeRangeIsText(): void {
		$type = $this->of('ex:p rdfs:range [ owl:unionOf ( ex:A ex:B ) ] .');

		$this->assertNull($type['class']);
		$this->assertSame(['type' => 'string'], $type['schema']);
		$this->assertStringContainsString('blank node', $type['warnings'][0]);
	}

	/**
	 * An enumeration with members becomes a string with enum; without members it has no enum.
	 *
	 * @return void
	 */
	public function testEnumerationMembersAndNoMembers(): void {
		$with = $this->of('ex:Kind rdfs:subClassOf schema:Enumeration . ex:oak a ex:Kind . ex:p rdfs:range ex:Kind .');
		$none = $this->of('ex:Kind rdfs:subClassOf schema:Enumeration . ex:p rdfs:range ex:Kind .');

		$this->assertSame(['https://example.org/v#oak'], $with['schema']['enum']);
		$this->assertArrayNotHasKey('enum', $none['schema']);
		$this->assertStringContainsString('members were not found', $none['warnings'][0]);
	}

}//end class
