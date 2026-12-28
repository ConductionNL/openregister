<?php

/**
 * Unit tests for QuadsFromJsonLd and LocalOnlyDocumentLoader.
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

use OCA\OpenRegister\Service\Rdf\QuadsFromJsonLd;
use OCA\OpenRegister\Service\Rdf\RdfRemoteContextRefused;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-every-syntax-must-carry-the-same-triples-as-the-json-ld
 */
class QuadsFromJsonLdTest extends TestCase {
	private const BASE = 'https://nc.example.org/index.php/apps/openregister/api/';
	private const DOC = self::BASE.'objects/vergunningen/vergunning/550e8400';
	private const CONTEXT_URL = self::BASE.'contexts/vergunningen/vergunning';
	private const GRAPH = self::BASE.'ld/vergunningen';
	private const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/** @return array<string, mixed> */
	private function context(): array {
		return [
			'@context' => [
				'schema' => 'https://schema.org/',
				'foaf' => 'http://xmlns.com/foaf/0.1/',
				'or' => 'https://openregister.app/ns#',
				'name' => 'schema:name',
				'title' => ['@id' => 'schema:title', '@container' => '@language'],
				'validFrom' => ['@id' => 'schema:validFrom', '@type' => 'xsd:date'],
				'xsd' => self::XSD,
				'count' => 'schema:count',
				'zaak' => ['@id' => 'schema:isRelatedTo', '@type' => '@id'],
			],
		];
	}

	/** @return array<string, mixed> The two-node document JsonLdSerializer renders. */
	private function document(): array {
		return [
			'@context' => self::CONTEXT_URL,
			'@graph' => [
				[
					'@id' => self::DOC.'#this',
					'@type' => 'schema:Permit',
					'name' => 'Kapvergunning',
					'title' => ['nl' => 'Vergunning', 'en' => 'Permit'],
					'validFrom' => '2026-12-28',
					'count' => 3,
					'zaak' => self::BASE.'objects/vergunningen/zaak/77#this',
					'foaf:isPrimaryTopicOf' => ['@id' => self::DOC],
				],
				[
					'@id' => self::DOC,
					'@type' => ['foaf:Document', 'or:ObjectDocument'],
					'foaf:primaryTopic' => ['@id' => self::DOC.'#this'],
					'or:version' => '1.0.0',
					'or:urn' => 'urn:nl:vergunningen:550e8400',
				],
			],
		];
	}

	/** @return array<int, array<string, string>> */
	private function quads(?string $graph = null): array {
		return (new QuadsFromJsonLd())->withContexts([self::CONTEXT_URL => $this->context()])->quads($this->document(), $graph);
	}

	/** @return array<int, string> */
	private function objectsOf(array $quads, string $predicate): array {
		$objects = array_column(array_filter($quads, static fn (array $q): bool => $q['predicate'] === $predicate), 'object');
		sort($objects);
		return $objects;
	}

	public function testMetadataOnDocumentDataOnThing(): void {
		foreach ($this->quads() as $quad) {
			if (str_starts_with($quad['predicate'], QuadsFromJsonLd::OR_NAMESPACE) === true) {
				$this->assertSame(self::DOC, $quad['subject']);
			}

			if (str_starts_with($quad['predicate'], 'https://schema.org/') === true) {
				$this->assertSame(self::DOC.'#this', $quad['subject']);
			}
		}

		$this->assertSame(['"1.0.0"'], $this->objectsOf($this->quads(), QuadsFromJsonLd::OR_NAMESPACE.'version'));
	}

	public function testMetaFalseStripsOrTerms(): void {
		$all = $this->quads();
		$stripped = (new QuadsFromJsonLd())->withoutMeta($all);

		$this->assertSame([], array_filter($stripped, static fn (array $q): bool => str_starts_with($q['predicate'], QuadsFromJsonLd::OR_NAMESPACE)));
		$this->assertSame([self::DOC.'#this'], $this->objectsOf($stripped, 'http://xmlns.com/foaf/0.1/primaryTopic'));
		$this->assertSame([self::DOC], $this->objectsOf($stripped, 'http://xmlns.com/foaf/0.1/isPrimaryTopicOf'));
		$this->assertCount(count($all) - 2, $stripped);
	}

	public function testLanguageMapBecomesTaggedLiterals(): void {
		$this->assertSame(['"Permit"@en', '"Vergunning"@nl'], $this->objectsOf($this->quads(), 'https://schema.org/title'));
	}

	public function testDatatypesFollowTheContext(): void {
		$quads = $this->quads();
		$this->assertSame(['"2026-12-28"^^'.self::XSD.'date'], $this->objectsOf($quads, 'https://schema.org/validFrom'));
		$this->assertSame(['"3"^^'.self::XSD.'integer'], $this->objectsOf($quads, 'https://schema.org/count'));
		$this->assertSame(['"Kapvergunning"'], $this->objectsOf($quads, 'https://schema.org/name'));
	}

	public function testRelationIsTheRelatedThingIri(): void {
		$this->assertSame([self::BASE.'objects/vergunningen/zaak/77#this'], $this->objectsOf($this->quads(), 'https://schema.org/isRelatedTo'));
	}

	public function testGraphIsTheRegisterIri(): void {
		$this->assertSame([self::GRAPH], array_values(array_unique(array_column($this->quads(self::GRAPH), 'graph'))));
		$this->assertSame([], array_column($this->quads(), 'graph'));
	}

	public function testRemoteContextIsRefusedWithoutFetching(): void {
		$document = $this->document();
		$document['@context'] = 'https://schema.org/';

		$this->expectException(RdfRemoteContextRefused::class);
		$this->expectExceptionMessage('https://schema.org/');
		(new QuadsFromJsonLd())->quads($document, null);
	}

	public function testOwnContextIsNotServedWithoutBeingGiven(): void {
		$this->expectException(RdfRemoteContextRefused::class);
		(new QuadsFromJsonLd())->quads($this->document(), null);
	}

	public function testWithContextsLeavesTheOriginalUnchanged(): void {
		$original = new QuadsFromJsonLd();
		$configured = $original->withContexts([self::CONTEXT_URL => $this->context()]);

		$this->assertNotSame($original, $configured);
		$this->assertNotEmpty($configured->quads($this->document(), null));
	}
}
