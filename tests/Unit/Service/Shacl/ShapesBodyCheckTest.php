<?php

/**
 * ShapesBodyCheckTest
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

use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\Shacl\ShapesBodyCheck;
use OCA\OpenRegister\Tests\Unit\Db\Schema\ConfigurationEntryRulesTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A shacl slice whose body does not parse is refused on save with
 * shapes_parse_failed, naming the line (shacl-validation REQ-SHV-002).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesBodyCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\VocabularyEntries::class)]
class ShapesBodyCheckTest extends TestCase
{

	/**
	 * A Turtle document of 42 lines whose last statement misses its closing dot.
	 *
	 * @return string The document.
	 */
	private static function brokenOnLine42(): string {
		$lines = ['@prefix sh: <http://www.w3.org/ns/shacl#> .'];
		for ($line = 2; $line <= 41; $line++) {
			$lines[] = '<https://example.org/S'.$line.'> a sh:NodeShape .';
		}

		$lines[] = '<https://example.org/S42> a sh:NodeShape <https://example.org/x>';

		return implode("\n", $lines)."\n";
	}//end brokenOnLine42()

	/**
	 * A parse error names its line and the parser's message.
	 *
	 * @return void
	 */
	public function testAParseErrorNamesThePosition(): void {
		try {
			(new ShapesBodyCheck(parser: new RdfDocumentParser()))->refuseUnparseable(slice: ['body' => self::brokenOnLine42(), 'format' => 'turtle'], key: 'shapes.0');
			$this->fail(message: 'A broken body must be refused.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame(expected: 'shapes_parse_failed', actual: $refusal->getErrorCode());
			$this->assertSame(expected: 'shapes.0', actual: $refusal->getDetail()['key']);
			$this->assertSame(expected: 42, actual: $refusal->getDetail()['line']);
			$this->assertNotSame(expected: '', actual: $refusal->getDetail()['message']);
		}
	}//end testAParseErrorNamesThePosition()

	/**
	 * A body that parses passes, in Turtle and in JSON-LD.
	 *
	 * @return void
	 */
	public function testAParseableBodyPasses(): void {
		$check = new ShapesBodyCheck(parser: new RdfDocumentParser());
		$check->refuseUnparseable(slice: ['body' => ConfigurationEntryRulesTest::slice()['body'], 'format' => 'turtle'], key: 'shapes.0');
		$jsonLd = '{"@id": "https://example.org/S", "@type": "http://www.w3.org/ns/shacl#NodeShape"}';
		$check->refuseUnparseable(slice: ['body' => $jsonLd, 'format' => 'jsonld'], key: 'shapes.1');
		$this->addToAssertionCount(count: 2);
	}//end testAParseableBodyPasses()

	/**
	 * A schema save with a broken slice fails with shapes_parse_failed when the check is bound.
	 *
	 * @return void
	 */
	public function testASaveWithABrokenSliceIsRefused(): void {
		$slice = array_merge(ConfigurationEntryRulesTest::slice(), ['body' => self::brokenOnLine42()]);
		$check = new ConfigurationCheck(shapesBodies: new ShapesBodyCheck(parser: new RdfDocumentParser()));

		$this->expectException(exception: ShaclConfigurationException::class);
		$check->checked(configuration: ['shacl' => ['mode' => 'warn', 'shapes' => [$slice]]], properties: null);
	}//end testASaveWithABrokenSliceIsRefused()
}//end class
