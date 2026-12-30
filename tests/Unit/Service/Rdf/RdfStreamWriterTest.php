<?php

/**
 * Unit tests for RdfStreamWriter.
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

use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Service\Rdf\RdfFormat;
use OCA\OpenRegister\Service\Rdf\RdfSerialiserRegistry;
use OCA\OpenRegister\Service\Rdf\RdfStreamWriter;
use PHPUnit\Framework\TestCase;
use pietercolpaert\hardf\TriGParser;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-a-register-dump-must-stream-in-bounded-memory-and-be-closed-to-anonymous-callers-by-default
 */
class RdfStreamWriterTest extends TestCase {
	private const GRAPH = 'https://nc.example.org/index.php/apps/openregister/api/ld/vergunningen';

	/** @return array<int, array<string, string>> */
	private function page(int $page): array {
		$quads = [];
		for ($i = 0; $i < 3; $i++) {
			$doc = 'https://nc.example.org/objects/v/'.$page.'-'.$i;
			$quads[] = ['subject' => $doc.'#this', 'predicate' => 'https://schema.org/name', 'object' => '"Object '.$page.'-'.$i.'"'];
			$quads[] = ['subject' => $doc, 'predicate' => 'https://openregister.app/ns#version', 'object' => '"1"', 'graph' => 'https://other.example/graph'];
		}

		return $quads;
	}

	private function stream(RdfFormat $format): string {
		$writer = new RdfStreamWriter(format: $format);
		$out = $writer->open(RdfSerialiserRegistry::PREFIXES, self::GRAPH);
		foreach ([1, 2, 3] as $page) {
			$out .= $writer->write($this->page(page: $page));
		}

		return $out.$writer->close();
	}

	public function testTrigStreamPutsEveryQuadInTheRegisterGraph(): void {
		$parsed = (new TriGParser(['format' => 'trig']))->parse($this->stream(format: RdfFormat::TriG));

		$this->assertCount(expectedCount: 18, haystack: $parsed);
		$this->assertSame(expected: [self::GRAPH], actual: array_values(array_unique(array_column($parsed, 'graph'))));
	}

	public function testNQuadsStreamWritesOneLinePerQuadInTheRegisterGraph(): void {
		$lines = array_filter(explode("\n", $this->stream(format: RdfFormat::NQuads)));

		$this->assertCount(expectedCount: 18, haystack: $lines);
		foreach ($lines as $line) {
			$this->assertMatchesRegularExpression(pattern: '#<'.preg_quote(self::GRAPH, '#').'> ?\.$#', string: $line);
		}
	}

	public function testTurtleAndNTriplesStreamsHaveNoGraph(): void {
		$turtle = (new TriGParser(['format' => 'turtle']))->parse($this->stream(format: RdfFormat::Turtle));
		$ntriples = (new TriGParser(['format' => 'n-triples']))->parse($this->stream(format: RdfFormat::NTriples));
		$this->assertCount(expectedCount: 18, haystack: $turtle);
		$this->assertCount(expectedCount: 18, haystack: $ntriples);
		$this->assertStringNotContainsString(needle: self::GRAPH, haystack: $this->stream(format: RdfFormat::NTriples));
	}

	public function testJsonLdAndRdfXmlCannotStream(): void {
		foreach ([RdfFormat::JsonLd, RdfFormat::RdfXml] as $format) {
			try {
				new RdfStreamWriter(format: $format);
				$this->fail(message: $format->value.' must not stream.');
			} catch (InvalidArgumentException $exception) {
				$this->assertStringContainsString(needle: $format->value, haystack: $exception->getMessage());
			}
		}
	}

	public function testWriteBeforeOpenIsRefused(): void {
		$this->expectException(exception: LogicException::class);
		(new RdfStreamWriter(format: RdfFormat::NQuads))->write($this->page(page: 1));
	}
}
