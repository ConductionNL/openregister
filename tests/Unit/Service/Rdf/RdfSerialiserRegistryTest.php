<?php

/**
 * Unit tests for RdfSerialiserRegistry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Rdf;

use EasyRdf\Graph;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Rdf\RdfFormat;
use OCA\OpenRegister\Service\Rdf\RdfSerialiserRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pietercolpaert\hardf\TriGParser;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
class RdfSerialiserRegistryTest extends TestCase {
	private const DOC = 'https://nc.example.org/index.php/apps/openregister/api/objects/vergunningen/vergunning/550e8400';
	private const GRAPH = 'https://nc.example.org/index.php/apps/openregister/api/ld/vergunningen';

	/** @return array<int, array<string, string>> */
	private function quads(): array {
		$quads = [
			[self::DOC.'#this', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type', 'https://schema.org/Permit'],
			[self::DOC.'#this', 'https://schema.org/name', '"Kapvergunning \"Eik\""'],
			[self::DOC.'#this', 'https://schema.org/validFrom', '"2026-12-28"^^http://www.w3.org/2001/XMLSchema#date'],
			[self::DOC.'#this', 'https://schema.org/title', '"Vergunning"@nl'],
			[self::DOC.'#this', 'https://schema.org/isRelatedTo', 'https://nc.example.org/index.php/apps/openregister/api/objects/vergunningen/zaak/77#this'],
			[self::DOC.'#this', 'http://xmlns.com/foaf/0.1/isPrimaryTopicOf', self::DOC],
			[self::DOC, 'https://openregister.app/ns#version', '"1.0.0"'],
		];
		return array_map(static fn (array $t): array => ['subject' => $t[0], 'predicate' => $t[1], 'object' => $t[2], 'graph' => self::GRAPH], $quads);
	}

	/** @return array<int, string> Sorted triple keys, graph ignored. */
	private function triples(array $quads): array {
		$keys = array_map(static fn (array $q): string => $q['subject'].' '.$q['predicate'].' '.$q['object'], $quads);
		sort($keys);
		return $keys;
	}

	/** @return array<string, array{RdfFormat, string}> */
	public static function hardfFormats(): array {
		return [
			'turtle' => [RdfFormat::Turtle, 'turtle'],
			'ntriples' => [RdfFormat::NTriples, 'n-triples'],
			'nquads' => [RdfFormat::NQuads, 'n-quads'],
			'trig' => [RdfFormat::TriG, 'trig'],
		];
	}

	#[DataProvider('hardfFormats')]
	public function testEverySyntaxParsesBackToTheSameTriples(RdfFormat $format, string $parserFormat): void {
		$document = (new RdfSerialiserRegistry())->serialise($this->quads(), $format);
		$parsed = (new TriGParser(['format' => $parserFormat]))->parse($document);

		$this->assertSame(expected: $this->triples(quads: $this->quads()), actual: $this->triples(quads: $parsed));
	}

	public function testNamedGraphOnlyInNQuadsAndTrig(): void {
		$registry = new RdfSerialiserRegistry();
		foreach ([RdfFormat::NQuads, RdfFormat::TriG] as $format) {
			$parsed = (new TriGParser(['format' => $format === RdfFormat::NQuads ? 'n-quads' : 'trig']))->parse($registry->serialise($this->quads(), $format));
			$this->assertSame(expected: [self::GRAPH], actual: array_values(array_unique(array_column($parsed, 'graph'))));
		}

		$this->assertStringNotContainsString(needle: self::GRAPH, haystack: $registry->serialise($this->quads(), RdfFormat::NTriples));
		$this->assertStringNotContainsString(needle: self::GRAPH, haystack: $registry->serialise($this->quads(), RdfFormat::Turtle));
	}

	public function testRdfXmlHoldsTheSameTriples(): void {
		$xml = (new RdfSerialiserRegistry())->serialise($this->quads(), RdfFormat::RdfXml);
		$graph = new Graph();
		$graph->parse($xml, 'rdfxml');
		$roundTrip = (new TriGParser(['format' => 'n-triples']))->parse($graph->serialise('ntriples'));

		$this->assertSame(expected: $this->triples(quads: $this->quads()), actual: $this->triples(quads: $roundTrip));
	}

	public function testJsonLdIsNotWrittenFromQuads(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		(new RdfSerialiserRegistry())->serialise($this->quads(), RdfFormat::JsonLd);
	}
}
