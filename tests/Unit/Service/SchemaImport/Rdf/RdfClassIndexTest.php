<?php

/**
 * Unit test for browsing the classes of an RDF document (L5.2).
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

use EasyRdf\Graph;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassIndex;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010 browse: classes are listed with label, IRI, parent and property count; search
 * matches labels in any language and the IRI local name.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassIndex
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfClassIndexTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private function graph(): Graph {
		return (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl'));
	}

	public function testEveryClassIsListedWithItsParentAndPropertyCount(): void {
		$rows = (new RdfClassIndex())->search($this->graph(), '');

		$this->assertSame(expected: ['Boom', 'Loofboom', 'Perceel'], actual: array_column($rows, 'label'));
		$this->assertSame(
			expected: ['id' => self::EX.'Boom', 'label' => 'Boom', 'description' => 'Een boom in de openbare ruimte.', 'parent' => null, 'propertyCount' => 3],
			actual: $rows[0]
		);
		$this->assertSame(expected: self::EX.'Boom', actual: $rows[1]['parent']);
		$this->assertSame(expected: 0, actual: $rows[2]['propertyCount']);
	}

	public function testSearchMatchesALabelInAnyLanguage(): void {
		$rows = (new RdfClassIndex())->search($this->graph(), 'deciduous');

		$this->assertSame(expected: [self::EX.'Loofboom'], actual: array_column($rows, 'id'));
	}

	public function testSearchMatchesTheLocalNameCaseInsensitively(): void {
		$this->assertSame(expected: [self::EX.'Perceel'], actual: array_column((new RdfClassIndex())->search($this->graph(), 'PERCEEL'), 'id'));
	}

	public function testRowsFollowTheLanguageOrder(): void {
		$rows = (new RdfClassIndex(labels: new RdfLabels(languages: ['en'])))->search($this->graph(), 'boom');

		$this->assertSame(expected: ['Deciduous tree', 'Tree'], actual: array_column($rows, 'label'));
	}

	public function testStopClassesAndBlankNodesAreNotParents(): void {
		$graph = (new RdfDocumentParser())->parse(
			"@prefix ex: <https://example.org/v#> .\n@prefix owl: <http://www.w3.org/2002/07/owl#> .\n@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n"
			."ex:A a owl:Class ; rdfs:subClassOf owl:Thing , [ a owl:Restriction ] .\n[] a owl:Class .",
			['format' => 'turtle']
		);
		$rows = (new RdfClassIndex())->search($graph, '');

		$this->assertCount(expectedCount: 1, haystack: $rows);
		$this->assertNull(actual: $rows[0]['parent']);
	}
}
