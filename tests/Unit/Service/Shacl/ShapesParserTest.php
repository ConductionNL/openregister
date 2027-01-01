<?php

/**
 * ShapesParserTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\Shacl\ShapesDocument;
use OCA\OpenRegister\Service\Shacl\ShapesParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An attached shapes document is parsed within the 8 MiB cap, and a parse
 * error names its position (shacl-validation REQ-SHV-001).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Rdf\InlineJsonLdLoader::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Shacl\ShapesDocument::class)]
class ShapesParserTest extends TestCase
{

	/**
	 * The parser under test.
	 *
	 * @return ShapesParser The parser.
	 */
	private static function parser(): ShapesParser {
		return new ShapesParser(parser: new RdfDocumentParser());
	}//end parser()

	/**
	 * The refusal a call throws.
	 *
	 * @param callable $call The call.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	private function refusalOf(callable $call): ShaclConfigurationException {
		try {
			$call();
		} catch (ShaclConfigurationException $refusal) {
			return $refusal;
		}

		$this->fail(message: 'The document was not refused.');
	}//end refusalOf()

	/**
	 * A Turtle document parses into its shapes.
	 *
	 * @return void
	 */
	public function testATurtleDocumentParses(): void {
		$graph = self::parser()->parse(document: new ShapesDocument(body: "@prefix sh: <http://www.w3.org/ns/shacl#> .\n<https://example.org/PersonShape> a sh:NodeShape ; sh:targetClass <https://example.org/Person> .\n", about: ['format' => 'turtle']));

		$this->assertSame(
			expected: 'https://example.org/Person',
			actual: $graph->resource('https://example.org/PersonShape')->get('<http://www.w3.org/ns/shacl#targetClass>')->getUri()
		);
	}//end testATurtleDocumentParses()

	/**
	 * A missing dot on line 42 is refused as shapes_parse_failed on line 42.
	 *
	 * @return void
	 */
	public function testAParseErrorNamesThePosition(): void {
		$lines = ['@prefix sh: <http://www.w3.org/ns/shacl#> .'];
		for ($line = 2; $line <= 41; $line++) {
			$lines[] = '<https://example.org/S'.$line.'> a sh:NodeShape .';
		}

		$lines[] = '<https://example.org/S42> a sh:NodeShape <https://example.org/x>';

		$refusal = $this->refusalOf(call: fn () => self::parser()->parse(document: new ShapesDocument(body: implode("\n", $lines)."\n", about: ['format' => 'turtle'])));

		$this->assertSame(expected: 'shapes_parse_failed', actual: $refusal->getErrorCode());
		$this->assertSame(expected: 42, actual: $refusal->getDetail()['line']);
		$this->assertNotSame(expected: '', actual: $refusal->getDetail()['message']);
	}//end testAParseErrorNamesThePosition()

	/**
	 * A document over 8 MiB is refused before it is parsed.
	 *
	 * @return void
	 */
	public function testADocumentOverEightMibIsRefused(): void {
		$body = str_repeat('#', (ShapesParser::MAX_DOCUMENT_BYTES + 1));

		$refusal = $this->refusalOf(call: fn () => self::parser()->parse(document: new ShapesDocument(body: $body)));

		$this->assertSame(expected: 'shapes_too_large', actual: $refusal->getErrorCode());
		$this->assertSame(expected: ShapesParser::MAX_DOCUMENT_BYTES, actual: $refusal->getDetail()['limit']);
	}//end testADocumentOverEightMibIsRefused()

	/**
	 * A JSON-LD document with a remote context is refused, never fetched.
	 *
	 * @return void
	 */
	public function testARemoteJsonLdContextIsRefused(): void {
		$body = '{"@context": "https://example.org/context.jsonld", "@id": "https://example.org/S", "@type": "sh:NodeShape"}';

		$refusal = $this->refusalOf(call: fn () => self::parser()->parse(document: new ShapesDocument(body: $body, about: ['format' => 'jsonld'])));

		$this->assertSame(expected: 'shapes_parse_failed', actual: $refusal->getErrorCode());
		$this->assertStringContainsString(needle: 'https://example.org/context.jsonld', haystack: $refusal->getMessage());
	}//end testARemoteJsonLdContextIsRefused()
}//end class
