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
 * @uses \OCA\OpenRegister\Service\SchemaImport\Rdf\PositionedTurtleParser
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfClassDraftTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private function graph(string $name): Graph {
		return (new RdfDocumentParser())->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/'.$name));
	}

	private function drafter(RdfDraftOptions $options): RdfClassDraft {
		return new RdfClassDraft($options);
	}

	public function testShapesArePreferredOverRdfsWhenBothArePresent(): void {
		$both  = $this->graph('trees.ttl');
		$both->parse((string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/trees-shapes.ttl'), 'turtle');
		$draft = (new RdfClassDraft())->draft($both, self::EX.'Boom');

		$this->assertSame(['soort', 'staatOp'], $draft['required']);
		$this->assertArrayHasKey('kenmerk', $draft['properties']);
		$this->assertSame([], $draft['parents']);
	}

	public function testRdfsIsUsedWhenPreferShapesIsOff(): void {
		$draft = $this->drafter(new RdfDraftOptions(['preferShapes' => false]))->draft($this->graph('trees-shapes.ttl'), self::EX.'Boom');

		$this->assertSame([], $draft['required']);
		$this->assertArrayNotHasKey('kenmerk', $draft['properties']);
	}

	public function testRdfsIsUsedWhenTheClassHasNoShape(): void {
		$draft = (new RdfClassDraft())->draft($this->graph('trees.ttl'), self::EX.'Loofboom');

		$this->assertSame([self::EX.'Boom'], $draft['parents']);
		$this->assertSame([], $draft['required']);
		$this->assertSame('Loofboom', $draft['title']);
	}

	public function testASeparateShapesGraphIsRead(): void {
		$draft = $this->drafter(new RdfDraftOptions(['shapes' => $this->graph('trees-shapes.ttl')]))->draft($this->graph('trees.ttl'), self::EX.'Boom');

		$this->assertSame(['soort', 'staatOp'], $draft['required']);
		$this->assertSame('Boom', $draft['title']);
	}

	public function testTheLabelLanguagesReachBothPaths(): void {
		$english = $this->drafter(new RdfDraftOptions(['labelLanguages' => ['en']]));

		$this->assertSame('Tree', $english->draft($this->graph('trees-shapes.ttl'), self::EX.'Boom')['title']);
		$this->assertSame('Tree', $english->draft($this->graph('trees.ttl'), self::EX.'Boom')['title']);
	}

	public function testAncestorsAddTheirPropertiesWhenAskedFor(): void {
		$direct    = (new RdfClassDraft())->draft($this->graph('trees.ttl'), self::EX.'Loofboom');
		$inherited = $this->drafter(new RdfDraftOptions(['includeAncestors' => true]))->draft($this->graph('trees.ttl'), self::EX.'Loofboom');

		$this->assertSame([], $direct['properties']);
		$this->assertSame(['plantdatum', 'soort'], array_keys($inherited['properties']));
		$this->assertSame(['staatOp'], array_column($inherited['references'], 'property'));
		$this->assertSame([self::EX.'Boom'], $inherited['parents']);
	}

	public function testAncestorsStopAtTheStopClassesAndAtACycle(): void {
		$graph = (new RdfDocumentParser())->parse(
			"@prefix ex: <https://example.org/v#> .\n@prefix owl: <http://www.w3.org/2002/07/owl#> .\n@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .\n@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .\n"
			."ex:A a owl:Class ; rdfs:subClassOf ex:B .\nex:B a owl:Class ; rdfs:subClassOf ex:A , owl:Thing .\n"
			."ex:b a owl:DatatypeProperty ; rdfs:domain ex:B ; rdfs:range xsd:string .\nex:t a owl:DatatypeProperty ; rdfs:domain owl:Thing ; rdfs:range xsd:string .",
			['format' => 'turtle']
		);
		$draft = $this->drafter(new RdfDraftOptions(['includeAncestors' => true]))->draft($graph, 'https://example.org/v#A');

		$this->assertSame(['b'], array_keys($draft['properties']));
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
		$options = new RdfDraftOptions(['profiles' => [$this->markingProfile('first'), 'not a profile', $this->markingProfile('second')]]);

		$draft = $this->drafter($options)->draft($this->graph('trees.ttl'), self::EX.'Loofboom');

		$this->assertSame(['first', 'second'], $draft['required']);
	}

	public function testAShapeWinsOverEveryProfile(): void {
		$options = new RdfDraftOptions(['profiles' => [$this->markingProfile('mim')]]);

		$draft = $this->drafter($options)->draft($this->graph('trees-shapes.ttl'), self::EX.'Boom');

		$this->assertSame(['soort', 'staatOp'], $draft['required']);
	}

	public function testProfilesAlsoRunWhenShapesAreNotPreferred(): void {
		$options = new RdfDraftOptions(['preferShapes' => false, 'profiles' => [$this->markingProfile('mim')]]);

		$draft = $this->drafter($options)->draft($this->graph('trees-shapes.ttl'), self::EX.'Boom');

		$this->assertSame(['mim'], $draft['required']);
	}
}
