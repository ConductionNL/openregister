<?php

/**
 * Unit test for the declared version of an RDF document (L5.2).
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
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentVersion;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: upstream.version is the document's owl:versionInfo, pav:version,
 * dcterms:modified or schema:schemaVersion, in that order; null without one.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentVersion
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\InlineJsonLdLoader
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfDocumentVersionTest extends TestCase {

	private function versionOf(string $turtle): ?string {
		$prefixes = "@prefix ex: <https://example.org/v#> .\n@prefix owl: <http://www.w3.org/2002/07/owl#> .\n@prefix dct: <http://purl.org/dc/terms/> .\n";
		return (new RdfDocumentVersion())->of((new RdfDocumentParser())->parse($prefixes.$turtle, ['format' => 'turtle']));
	}

	public function testTheOntologyVersionInfoIsTheVersion(): void {
		$this->assertSame(expected: '1.0.0', actual: (new RdfDocumentVersion())->of((new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees.ttl'))));
	}

	public function testVersionInfoWinsOverModified(): void {
		$this->assertSame(expected: '2.1', actual: $this->versionOf(turtle: "ex: a owl:Ontology ; dct:modified \"2026-12-01\" ; owl:versionInfo \"2.1\" ."));
	}

	public function testModifiedIsUsedWithoutAVersionInfo(): void {
		$this->assertSame(expected: '2026-12-01', actual: $this->versionOf(turtle: "ex:doc dct:modified \"2026-12-01\" ."));
	}

	public function testTheSchemaOrgSchemaVersionIsRead(): void {
		$jsonld = '{"@context": {"schema": "https://schema.org/"}, "@id": "https://schema.org/", "schema:schemaVersion": "30.1"}';

		$this->assertSame(expected: '30.1', actual: (new RdfDocumentVersion())->of((new RdfDocumentParser())->parse($jsonld)));
	}

	public function testADocumentWithoutAVersionHasNone(): void {
		$this->assertNull(actual: $this->versionOf(turtle: 'ex:A a owl:Class .'));
	}
}
