<?php

/**
 * Unit test for choosing the SHACL or the RDFS draft of a class (L5.3).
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
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassDraft;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftProfile;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: shapes are preferred over the RDFS reading when both are present and
 * preferShapes is on; a separate shapes graph is used when the provider names one.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfClassDraft
 * @covers \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDraftOptions
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeMapper
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfShapeProperty
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfsClassMapper
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfRangeType
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLabels
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfLocalName
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\XsdDatatypeMap
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfClassDraftTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private function graph(string $name): Graph {
		return (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/'.$name));
	}

	private function drafter(RdfDraftOptions $options): RdfClassDraft {
		return new RdfClassDraft(options: $options);
	}

	public function testShapesArePreferredOverRdfsWhenBothArePresent(): void {
		$both  = $this->graph(name: 'trees.ttl');
		$both->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees-shapes.ttl'), 'turtle');
		$draft = (new RdfClassDraft())->draft($both, self::EX.'Boom');

		$this->assertSame(expected: ['soort', 'staatOp'], actual: $draft['required']);
		$this->assertArrayHasKey(key: 'kenmerk', array: $draft['properties']);
		$this->assertSame(expected: [], actual: $draft['parents']);
	}

	public function testRdfsIsUsedWhenPreferShapesIsOff(): void {
		$draft = $this->drafter(options: new RdfDraftOptions(record: ['preferShapes' => false]))->draft($this->graph(name: 'trees-shapes.ttl'), self::EX.'Boom');

		$this->assertSame(expected: [], actual: $draft['required']);
		$this->assertArrayNotHasKey(key: 'kenmerk', array: $draft['properties']);
	}

	public function testRdfsIsUsedWhenTheClassHasNoShape(): void {
		$draft = (new RdfClassDraft())->draft($this->graph(name: 'trees.ttl'), self::EX.'Loofboom');

		$this->assertSame(expected: [self::EX.'Boom'], actual: $draft['parents']);
		$this->assertSame(expected: [], actual: $draft['required']);
		$this->assertSame(expected: 'Loofboom', actual: $draft['title']);
	}

	public function testASeparateShapesGraphIsRead(): void {
		$draft = $this->drafter(options: new RdfDraftOptions(record: ['shapes' => $this->graph(name: 'trees-shapes.ttl')]))->draft($this->graph(name: 'trees.ttl'), self::EX.'Boom');

		$this->assertSame(expected: ['soort', 'staatOp'], actual: $draft['required']);
		$this->assertSame(expected: 'Boom', actual: $draft['title']);
	}

	public function testTheLabelLanguagesReachBothPaths(): void {
		$english = $this->drafter(options: new RdfDraftOptions(record: ['labelLanguages' => ['en']]));

		$this->assertSame(expected: 'Tree', actual: $english->draft($this->graph(name: 'trees-shapes.ttl'), self::EX.'Boom')['title']);
		$this->assertSame(expected: 'Tree', actual: $english->draft($this->graph(name: 'trees.ttl'), self::EX.'Boom')['title']);
	}

	public function testAncestorsAddTheirPropertiesWhenAskedFor(): void {
		$direct    = (new RdfClassDraft())->draft($this->graph(name: 'trees.ttl'), self::EX.'Loofboom');
		$inherited = $this->drafter(options: new RdfDraftOptions(record: ['includeAncestors' => true]))->draft($this->graph(name: 'trees.ttl'), self::EX.'Loofboom');

		$this->assertSame(expected: [], actual: $direct['properties']);
		$this->assertSame(expected: ['plantdatum', 'soort'], actual: array_keys($inherited['properties']));
		$this->assertSame(expected: ['staatOp'], actual: array_column($inherited['references'], 'property'));
		$this->assertSame(expected: [self::EX.'Boom'], actual: $inherited['parents']);
	}

	public function testAncestorsStopAtTheStopClassesAndAtACycle(): void {
		$graph = (new RdfDocumentParser())->parse(
			"@prefix ex: <https://example.org/v#> .\n@prefix owl: <http://www.w3.org/2002/07/owl#> .\n@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n"
			."ex:A a owl:Class ; rdfs:subClassOf ex:B .\nex:B a owl:Class ; rdfs:subClassOf ex:A , owl:Thing .\n"
			."ex:b a owl:DatatypeProperty ; rdfs:domain ex:B ; rdfs:range xsd:string .\nex:t a owl:DatatypeProperty ; rdfs:domain owl:Thing ; rdfs:range xsd:string .",
			['format' => 'turtle']
		);
		$draft = $this->drafter(options: new RdfDraftOptions(record: ['includeAncestors' => true]))->draft($graph, 'https://example.org/v#A');

		$this->assertSame(expected: ['b'], actual: array_keys($draft['properties']));
	}

	private function markingProfile(string $mark): RdfDraftProfile {
		return new class ($mark) implements RdfDraftProfile {
			public function __construct(private readonly string $mark) {
			}

			public function apply(Graph $graph, string $classIri, array $draft): array {
				$draft['required'][] = $this->mark;
				return $draft;
			}
		};
	}

	public function testProfilesRefineTheRdfsDraftInOrder(): void {
		$options = new RdfDraftOptions(record: ['profiles' => [$this->markingProfile(mark: 'first'), 'not a profile', $this->markingProfile(mark: 'second')]]);

		$draft = $this->drafter(options: $options)->draft($this->graph(name: 'trees.ttl'), self::EX.'Loofboom');

		$this->assertSame(expected: ['first', 'second'], actual: $draft['required']);
	}

	public function testAShapeWinsOverEveryProfile(): void {
		$options = new RdfDraftOptions(record: ['profiles' => [$this->markingProfile(mark: 'mim')]]);

		$draft = $this->drafter(options: $options)->draft($this->graph(name: 'trees-shapes.ttl'), self::EX.'Boom');

		$this->assertSame(expected: ['soort', 'staatOp'], actual: $draft['required']);
	}

	public function testProfilesAlsoRunWhenShapesAreNotPreferred(): void {
		$options = new RdfDraftOptions(record: ['preferShapes' => false, 'profiles' => [$this->markingProfile(mark: 'mim')]]);

		$draft = $this->drafter(options: $options)->draft($this->graph(name: 'trees-shapes.ttl'), self::EX.'Boom');

		$this->assertSame(expected: ['mim'], actual: $draft['required']);
	}
}
