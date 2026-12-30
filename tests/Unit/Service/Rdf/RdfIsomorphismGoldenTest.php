<?php

/**
 * Golden test: every RDF syntax carries the triples of the JSON-LD.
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
use OCA\OpenRegister\Service\Rdf\QuadsFromJsonLd;
use OCA\OpenRegister\Service\Rdf\RdfFormat;
use OCA\OpenRegister\Service\Rdf\RdfSerialiserRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pietercolpaert\hardf\TriGParser;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class RdfIsomorphismGoldenTest extends TestCase {
	private const DOC = 'https://nc.example.org/index.php/apps/openregister/api/objects/vergunningen/vergunning/550e8400';
	private const GRAPH = 'https://nc.example.org/index.php/apps/openregister/api/ld/vergunningen';

	/** @return array<string, mixed> A fixture with string, date, boolean, integer, relation, array, nested object and language map. */
	private function document(): array {
		return [
			'@context' => [
				'schema' => 'https://schema.org/',
				'xsd' => 'http://www.w3.org/2001/XMLSchema#',
				'foaf' => 'http://xmlns.com/foaf/0.1/',
				'or' => 'https://openregister.app/ns#',
				'name' => 'schema:name',
				'validFrom' => ['@id' => 'schema:validFrom', '@type' => 'xsd:date'],
				'active' => 'schema:active',
				'count' => 'schema:count',
				'keywords' => 'schema:keywords',
				'title' => ['@id' => 'schema:title', '@container' => '@language'],
				'zaak' => ['@id' => 'schema:isRelatedTo', '@type' => '@id'],
				'address' => 'schema:address',
				'street' => 'schema:streetAddress',
			],
			'@graph' => [
				[
					'@id' => self::DOC.'#this',
					'@type' => 'schema:Permit',
					'name' => 'Kapvergunning "Eik" met ünïcode',
					'validFrom' => '2026-12-28',
					'active' => true,
					'count' => 42,
					'keywords' => ['bomen', 'kap'],
					'title' => ['nl' => 'Vergunning', 'en' => 'Permit'],
					'zaak' => 'https://nc.example.org/index.php/apps/openregister/api/objects/vergunningen/zaak/77#this',
					'address' => ['street' => 'Dorpsstraat 1'],
					'foaf:isPrimaryTopicOf' => ['@id' => self::DOC],
				],
				[
					'@id' => self::DOC,
					'@type' => ['foaf:Document', 'or:ObjectDocument'],
					'foaf:primaryTopic' => ['@id' => self::DOC.'#this'],
					'or:version' => '1.0.0',
				],
			],
		];
	}

	/** @return array<int, array<string, string>> */
	private function jsonLdQuads(): array {
		return (new QuadsFromJsonLd())->quads($this->document(), self::GRAPH);
	}

	/** @return array<int, string> Triples with blank node labels made equal (the fixture has one blank node). */
	private function canonical(array $quads): array {
		$triples = array_map(
			static fn (array $q): string => implode(' ', array_map(static fn (string $t): string => str_starts_with($t, '_:') ? '_:b' : $t, [$q['subject'], $q['predicate'], $q['object']])),
			$quads
		);
		sort($triples);
		return $triples;
	}

	/** @return array<string, array{RdfFormat, string}> */
	public static function formats(): array {
		return [
			'turtle' => [RdfFormat::Turtle, 'turtle'],
			'ntriples' => [RdfFormat::NTriples, 'n-triples'],
			'nquads' => [RdfFormat::NQuads, 'n-quads'],
			'trig' => [RdfFormat::TriG, 'trig'],
			'rdfxml' => [RdfFormat::RdfXml, 'rdfxml'],
		];
	}

	#[DataProvider('formats')]
	public function testEveryFormatMatchesJsonLd(RdfFormat $format, string $parser): void {
		$document = (new RdfSerialiserRegistry())->serialise($this->jsonLdQuads(), $format);
		if ($parser === 'rdfxml') {
			$graph = new Graph();
			$graph->parse($document, 'rdfxml');
			$document = $graph->serialise('ntriples');
			$parser = 'n-triples';
		}

		$parsed = (new TriGParser(['format' => $parser]))->parse($document);
		$this->assertSame(expected: $this->canonical(quads: $this->jsonLdQuads()), actual: $this->canonical(quads: $parsed));
	}

	public function testSubjectIriIsStableAcrossFormats(): void {
		$subjects = array_values(array_unique(array_filter(array_column($this->jsonLdQuads(), 'subject'), static fn (string $s): bool => str_starts_with($s, '_:') === false)));
		sort($subjects);
		$this->assertSame(expected: [self::DOC, self::DOC.'#this'], actual: $subjects);

		$turtle = (new TriGParser(['format' => 'turtle']))->parse((new RdfSerialiserRegistry())->serialise($this->jsonLdQuads(), RdfFormat::Turtle));
		$this->assertContains(needle: self::DOC.'#this', haystack: array_column($turtle, 'subject'));
		$this->assertContains(needle: self::DOC, haystack: array_column($turtle, 'subject'));
	}
}
