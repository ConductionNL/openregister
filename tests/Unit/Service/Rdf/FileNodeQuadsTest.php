<?php

/**
 * Unit tests for FileNodeQuads.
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

use OCA\OpenRegister\Service\Rdf\FileNodeQuads;
use OCA\OpenRegister\Service\Rdf\RdfFormat;
use OCA\OpenRegister\Service\Rdf\RdfSerialiserRegistry;
use PHPUnit\Framework\TestCase;
use pietercolpaert\hardf\TriGParser;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class FileNodeQuadsTest extends TestCase {
	private const THING = 'https://nc.example.org/objects/v/vergunning/1#this';
	private const URL = 'https://nc.example.org/s/AbC/download';
	private const GRAPH = 'https://nc.example.org/ld/v';

	/** @return array<string, mixed> */
	private function file(): array {
		return ['id' => 12, 'title' => 'besluit.pdf', 'type' => 'application/pdf', 'size' => 2048, 'modified' => '2026-12-28T09:00:00+00:00', 'accessUrl' => 'https://nc.example.org/s/AbC', 'downloadUrl' => self::URL];
	}

	public function testFileIsAMediaObjectNodeNamedByItsDownloadUrl(): void {
		$quads = (new FileNodeQuads())->quads([$this->file()], self::THING);
		$byPredicate = array_column($quads, 'object', 'predicate');

		$this->assertSame(expected: ['subject' => self::THING, 'predicate' => 'https://schema.org/associatedMedia', 'object' => self::URL], actual: $quads[0]);
		$this->assertSame(expected: 'https://schema.org/MediaObject', actual: $byPredicate['http://www.w3.org/1999/02/22-rdf-syntax-ns#type']);
		$this->assertSame(expected: '"besluit.pdf"', actual: $byPredicate['https://schema.org/name']);
		$this->assertSame(expected: '"application/pdf"', actual: $byPredicate['https://schema.org/encodingFormat']);
		$this->assertSame(expected: '"2048"^^http://www.w3.org/2001/XMLSchema#integer', actual: $byPredicate['https://schema.org/contentSize']);
		$this->assertSame(expected: '"2026-12-28T09:00:00+00:00"^^http://www.w3.org/2001/XMLSchema#dateTime', actual: $byPredicate['https://schema.org/dateModified']);
		$this->assertSame(expected: [self::THING, self::URL], actual: array_values(array_unique(array_column($quads, 'subject'))));
	}

	public function testUnsharedFileGetsNoNodeAndEmptyValuesAreLeftOut(): void {
		$unshared = ['title' => 'concept.docx', 'downloadUrl' => null];
		$bare = ['downloadUrl' => self::URL, 'title' => '', 'size' => null];

		$this->assertSame(expected: [], actual: (new FileNodeQuads())->quads([$unshared], self::THING));
		$this->assertCount(expectedCount: 2, haystack: (new FileNodeQuads())->quads([$bare], self::THING));
	}

	public function testQuadsAreInTheGraphAndSerialise(): void {
		$builder = new FileNodeQuads();
		$quads = $builder->withGraph(self::GRAPH)->quads([$this->file()], self::THING);

		$this->assertSame(expected: [self::GRAPH], actual: array_values(array_unique(array_column($quads, 'graph'))));
		$this->assertSame(expected: [], actual: array_column($builder->quads([$this->file()], self::THING), 'graph'));
		$parsed = (new TriGParser(['format' => 'trig']))->parse((new RdfSerialiserRegistry())->serialise($quads, RdfFormat::TriG));
		$this->assertCount(expectedCount: count($quads), haystack: $parsed);
	}
}
