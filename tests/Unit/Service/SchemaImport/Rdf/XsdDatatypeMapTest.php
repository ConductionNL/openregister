<?php

/**
 * Unit test for the XSD datatype table of the RDF import path (L5.3).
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

use OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyTables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: XSD datatypes map through the table of design.md 6b; everything else is a
 * string with x-source-datatype (geometry included), and every format the table writes is
 * one OpenRegister accepts.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class XsdDatatypeMapTest extends TestCase {

	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * @return array<string, array{0: string, 1: array<string, string>}>
	 */
	public static function table(): array {
		return [
			'string' => [self::XSD.'string', ['type' => 'string']],
			'langString' => ['http://www.w3.org/1999/02/22-rdf-syntax-ns#langString', ['type' => 'string']],
			'boolean' => [self::XSD.'boolean', ['type' => 'boolean']],
			'integer' => [self::XSD.'integer', ['type' => 'integer']],
			'int' => [self::XSD.'int', ['type' => 'integer']],
			'long' => [self::XSD.'long', ['type' => 'integer']],
			'nonNegativeInteger' => [self::XSD.'nonNegativeInteger', ['type' => 'integer']],
			'positiveInteger' => [self::XSD.'positiveInteger', ['type' => 'integer']],
			'decimal' => [self::XSD.'decimal', ['type' => 'number']],
			'float' => [self::XSD.'float', ['type' => 'number']],
			'double' => [self::XSD.'double', ['type' => 'number']],
			'date' => [self::XSD.'date', ['type' => 'string', 'format' => 'date']],
			'dateTime' => [self::XSD.'dateTime', ['type' => 'string', 'format' => 'date-time']],
			'time' => [self::XSD.'time', ['type' => 'string', 'format' => 'time']],
			'duration' => [self::XSD.'duration', ['type' => 'string', 'format' => 'duration']],
			'anyURI' => [self::XSD.'anyURI', ['type' => 'string', 'format' => 'uri']],
		];
	}

	/**
	 * @param array<string, string> $expected
	 */
	#[DataProvider('table')]
	public function testXsdDatatypesMapThroughTheTable(string $datatype, array $expected): void {
		$this->assertSame(expected: $expected, actual: (new XsdDatatypeMap())->map($datatype));
		$this->assertTrue(condition: (new XsdDatatypeMap())->knows($datatype));
	}

	public function testOtherDatatypesBecomeAStringThatKeepsTheirDatatype(): void {
		$map = new XsdDatatypeMap();

		$this->assertSame(expected: ['type' => 'string', 'x-source-datatype' => self::XSD.'gYear'], actual: $map->map(self::XSD.'gYear'));
		$this->assertFalse(condition: $map->knows(self::XSD.'gYear'));
	}

	public function testGeometryBecomesAStringWithItsSourceDatatype(): void {
		$wkt = 'http://www.opengis.net/ont/geosparql#wktLiteral';

		$this->assertSame(expected: ['type' => 'string', 'x-source-datatype' => $wkt], actual: (new XsdDatatypeMap())->map($wkt));
	}

	public function testALocalNameOutsideTheXsdNamespaceIsNotMistakenForXsd(): void {
		$this->assertSame(expected: 'https://example.org/string', actual: (new XsdDatatypeMap())->map('https://example.org/string')['x-source-datatype']);
	}

	public function testEveryFormatTheTableWritesIsAcceptedByOpenRegister(): void {
		foreach (self::table() as [$datatype]) {
			$format = (new XsdDatatypeMap())->map($datatype)['format'] ?? '';
			$this->assertContains(needle: $format, haystack: PropertyVocabularyTables::stringFormats(), message: $datatype);
		}
	}

	public function testSchemaOrgDatatypesMapInBothSchemes(): void {
		$map = new XsdDatatypeMap();

		$this->assertSame(expected: ['type' => 'string'], actual: $map->map('https://schema.org/Text'));
		$this->assertSame(expected: ['type' => 'string', 'format' => 'uri'], actual: $map->map('http://schema.org/URL'));
		$this->assertSame(expected: ['type' => 'string', 'format' => 'date-time'], actual: $map->map('https://schema.org/DateTime'));
		$this->assertSame(expected: ['type' => 'integer'], actual: $map->map('https://schema.org/Integer'));
		$this->assertTrue(condition: $map->knows('https://schema.org/Boolean'));
	}

	public function testASchemaOrgClassIsNotADatatype(): void {
		$this->assertFalse(condition: (new XsdDatatypeMap())->knows('https://schema.org/PostalAddress'));
	}
}
