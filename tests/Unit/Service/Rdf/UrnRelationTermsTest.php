<?php

/**
 * Unit tests for UrnRelationTerms.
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

use OCA\OpenRegister\Service\Rdf\UrnRelationTerms;
use OCA\OpenRegister\Service\UrnServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class UrnRelationTermsTest extends TestCase {
	private const THING = 'https://nc.example.org/objects/v/vergunning/1#this';
	private const GRAPH = 'https://nc.example.org/ld/v';
	private const LOCAL = 'urn:nl:or:test:v:zaak:77';
	private const FOREIGN = 'urn:nl:or:elsewhere:v:zaak:88';
	private const ZAAK = 'https://nc.example.org/objects/v/zaak/77';

	private function terms(): UrnRelationTerms {
		$urns = $this->createMock(originalClassName: UrnServiceInterface::class);
		$urns->method('resolveUrl')->willReturnCallback(static fn (string $urn): ?string => $urn === self::LOCAL ? self::ZAAK : null);
		return new UrnRelationTerms(urns: $urns);
	}

	private function quad(string $object): array {
		return ['subject' => self::THING, 'predicate' => 'https://schema.org/isRelatedTo', 'object' => $object, 'graph' => self::GRAPH];
	}

	public function testLocalUrnBecomesTheRelatedThingIri(): void {
		$this->assertSame(expected: [$this->quad(object: self::ZAAK.'#this')], actual: $this->terms()->apply([$this->quad(object: self::LOCAL)]));
	}

	public function testUnresolvedUrnBecomesAMarkedBlankNode(): void {
		$quads = $this->terms()->apply([$this->quad(object: self::FOREIGN), $this->quad(object: self::FOREIGN)]);

		$this->assertCount(expectedCount: 4, haystack: $quads);
		$node = $quads[0]['object'];
		$this->assertStringStartsWith(prefix: '_:', string: $node);
		$this->assertSame(expected: $node, actual: $quads[1]['object']);
		$this->assertSame(expected: ['subject' => $node, 'predicate' => UrnRelationTerms::URN, 'object' => '"'.self::FOREIGN.'"', 'graph' => self::GRAPH], actual: $quads[2]);
		$this->assertSame(expected: ['subject' => $node, 'predicate' => UrnRelationTerms::UNRESOLVED, 'object' => '"true"^^http://www.w3.org/2001/XMLSchema#boolean', 'graph' => self::GRAPH], actual: $quads[3]);
	}

	public function testOtherObjectsAndUrnLiteralsAreLeftAlone(): void {
		$quads = [$this->quad(object: 'https://example.org/x'), $this->quad(object: '"'.self::LOCAL.'"')];
		$this->assertSame(expected: $quads, actual: $this->terms()->apply($quads));
	}

	public function testTwoUnresolvedUrnsGetTwoNodes(): void {
		$quads = $this->terms()->apply([$this->quad(object: self::FOREIGN), $this->quad(object: 'urn:nl:or:elsewhere:v:zaak:99')]);
		$this->assertNotSame(expected: $quads[0]['object'], actual: $quads[1]['object']);
		$this->assertCount(expectedCount: 6, haystack: $quads);
	}
}
