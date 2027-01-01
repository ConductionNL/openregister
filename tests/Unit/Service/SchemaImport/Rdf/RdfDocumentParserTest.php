<?php

/**
 * Unit test for the Turtle and JSON-LD parser of the RDF import path (L5.2).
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

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-010: Turtle and JSON-LD parse into one graph; an unparseable document is refused
 * with 422 rdf_parse_failed and its position; a JSON-LD context is never fetched.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Rdf\InlineJsonLdLoader::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
class RdfDocumentParserTest extends TestCase {

	private const EX = 'https://example.org/vocab/trees#';

	private function fixture(string $name): string {
		return (string) file_get_contents(__DIR__.'/../../../../fixtures/schema-import/rdf/'.$name);
	}

	public function testTurtleParsesIntoAGraphWithClassesAndLabels(): void {
		$graph = (new RdfDocumentParser())->parse($this->fixture('trees.ttl'), ['format' => 'turtle', 'url' => 'https://example.org/vocab/trees.ttl']);

		$boom = $graph->resource(self::EX.'Boom');
		$this->assertTrue($boom->isA('rdfs:Class'));
		$this->assertSame('Boom', (string) $boom->getLiteral('rdfs:label', 'nl'));
		$this->assertSame('Tree', (string) $boom->getLiteral('rdfs:label', 'en'));
		$this->assertSame(self::EX.'Boom', $graph->resource(self::EX.'Loofboom')->getResource('rdfs:subClassOf')->getUri());
		$this->assertTrue($graph->resource(self::EX.'Perceel')->isA('owl:Class'));
	}

	public function testJsonLdParsesIntoTheSameShapeOfGraph(): void {
		$graph = (new RdfDocumentParser())->parse($this->fixture('trees.jsonld'));

		$this->assertTrue($graph->resource(self::EX.'Boom')->isA('rdfs:Class'));
		$this->assertSame('Boom', (string) $graph->resource(self::EX.'Boom')->getLiteral('rdfs:label', 'nl'));
		$this->assertSame(self::EX.'Boom', $graph->resource(self::EX.'Loofboom')->getResource('rdfs:subClassOf')->getUri());
		$this->assertSame(self::EX.'Perceel', $graph->resource(self::EX.'staatOp')->getResource('rdfs:range')->getUri());
	}

	public function testAutoDetectsJsonLdByItsOpeningBraceAndTurtleOtherwise(): void {
		$parser = new RdfDocumentParser();

		$this->assertSame('jsonld', $parser->resolveFormat("\xEF\xBB\xBF  {\"@context\": {}}", 'auto'));
		$this->assertSame('jsonld', $parser->resolveFormat('[]', 'auto'));
		$this->assertSame('turtle', $parser->resolveFormat('@prefix ex: <https://example.org/> .', 'auto'));
		$this->assertSame('turtle', $parser->resolveFormat('{', 'turtle'));
	}

	/**
	 * Scenario: Unparseable Turtle is refused with a position.
	 */
	public function testUnparseableTurtleIsRefusedWithAPosition(): void {
		try {
			(new RdfDocumentParser())->parse($this->fixture('trees-broken-line-42.ttl'), ['file' => 'trees-broken-line-42.ttl']);
			$this->fail('A Turtle syntax error must refuse the document');
		} catch (SchemaFetchException $e) {
			$this->assertSame('rdf_parse_failed', $e->errorCode);
			$this->assertSame(422, $e->httpStatus);
			$this->assertSame(42, $e->detail['line']);
			$this->assertIsInt($e->detail['column']);
			$this->assertSame('trees-broken-line-42.ttl', $e->detail['file']);
			$this->assertArrayNotHasKey('url', $e->detail);
			$this->assertNotSame('', $e->detail['message']);
			$this->assertStringNotContainsString(' on line ', $e->detail['message']);
			$this->assertStringStartsWith('line 42, column '.$e->detail['column'].': ', $e->getMessage());
		}
	}

	public function testInvalidJsonIsRefusedWithoutAPosition(): void {
		try {
			(new RdfDocumentParser())->parse('{"@context": ', ['format' => 'jsonld', 'url' => 'https://example.org/broken.jsonld']);
			$this->fail('Invalid JSON must refuse the document');
		} catch (SchemaFetchException $e) {
			$this->assertSame('rdf_parse_failed', $e->errorCode);
			$this->assertNull($e->detail['line']);
			$this->assertSame('https://example.org/broken.jsonld', $e->detail['url']);
		}
	}

	public function testARemoteJsonLdContextIsNeverFetched(): void {
		$document = '{"@context": "http://169.254.169.254/latest/meta-data/", "@id": "https://example.org/x", "name": "x"}';
		try {
			(new RdfDocumentParser())->parse($document);
			$this->fail('A remote context must refuse the document');
		} catch (SchemaFetchException $e) {
			$this->assertSame('rdf_parse_failed', $e->errorCode);
			$messages = [];
			for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
				$messages[] = $cause->getMessage();
			}

			$this->assertStringContainsString('is not loaded', implode(' | ', $messages));
		}
	}

	public function testALocalPathAsJsonLdContextIsNeverRead(): void {
		$document = '{"@context": "/etc/passwd", "@id": "https://example.org/x"}';
		$this->expectException(SchemaFetchException::class);
		(new RdfDocumentParser())->parse($document, ['format' => 'jsonld']);
	}

	public function testNamedGraphsInJsonLdAreLeftOut(): void {
		$document = '{"@context": {"ex": "'.self::EX.'"}, "@id": "ex:g", "@graph": [{"@id": "ex:Boom", "@type": "ex:Thing"}], "ex:note": "x"}';
		$graph = (new RdfDocumentParser())->parse($document);

		$this->assertSame('x', (string) $graph->resource(self::EX.'g')->getLiteral('<'.self::EX.'note>'));
		$this->assertFalse($graph->resource(self::EX.'Boom')->isA(self::EX.'Thing'));
	}

	public function testRelativeIrisResolveAgainstTheDocumentUrl(): void {
		$graph = (new RdfDocumentParser())->parse('<#Boom> a <http://www.w3.org/2000/01/rdf-schema#Class> .', ['format' => 'turtle', 'url' => 'https://example.org/vocab/trees.ttl']);

		$this->assertTrue($graph->resource('https://example.org/vocab/trees.ttl#Boom')->isA('rdfs:Class'));
	}

	/**
	 * @return array<string, array{0: int}>
	 */
	public static function commentLines(): array {
		return ['none' => [0], 'one' => [1], 'five' => [5], 'ten' => [10]];
	}

	/**
	 * The error names the line of the offending token, however many line feeds the parser stepped back over.
	 */
	#[DataProvider('commentLines')]
	public function testTheErrorLineIsTheLineOfTheOffendingToken(int $comments): void {
		$turtle = "@prefix ex: <https://example.org/> .\n".str_repeat("# note\n", $comments)."ex:a ex:b ex:c\nex:d ex:e ex:f .";
		try {
			(new RdfDocumentParser())->parse($turtle, ['format' => 'turtle']);
			$this->fail('A missing "." must refuse the document');
		} catch (SchemaFetchException $e) {
			$this->assertSame(3 + $comments, $e->detail['line']);
			$this->assertSame(2, $e->detail['column']);
		}
	}

	public function testLinesThatEndInANameDoNotMoveALaterErrorPosition(): void {
		$turtle = "@prefix ex: <https://example.org/> .\nex:a ex:b\n  ex:c .\nex:d ex:e\n  ex:f .\nex:g ex:h ex:i ex:j .";
		try {
			(new RdfDocumentParser())->parse($turtle, ['format' => 'turtle']);
			$this->fail('A fourth term must refuse the document');
		} catch (SchemaFetchException $e) {
			$this->assertSame(6, $e->detail['line']);
			$this->assertSame(17, $e->detail['column']);
		}
	}

	public function testTheLineCorrectionDoesNotChangeWhatIsParsed(): void {
		$graph = (new RdfDocumentParser())->parse("@prefix ex: <https://example.org/> .\nex:a ex:b\n  ex:c .\nex:d ex:e ex:f\n.", ['format' => 'turtle']);

		$this->assertSame('https://example.org/c', $graph->resource('https://example.org/a')->getResource('<https://example.org/b>')->getUri());
		$this->assertSame('https://example.org/f', $graph->resource('https://example.org/d')->getResource('<https://example.org/e>')->getUri());
	}
}
