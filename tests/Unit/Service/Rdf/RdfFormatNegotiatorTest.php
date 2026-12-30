<?php

/**
 * Unit tests for RdfFormatNegotiator and RdfFormatRegistry.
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

use OCA\OpenRegister\Service\Rdf\RdfFormat;
use OCA\OpenRegister\Service\Rdf\RdfFormatNegotiator;
use OCA\OpenRegister\Service\Rdf\RdfFormatRegistry;
use OCA\OpenRegister\Service\Rdf\UnknownRdfFormat;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-object-reads-must-serve-six-rdf-syntaxes-by-content-negotiation-and-by-format
 */
class RdfFormatNegotiatorTest extends TestCase {

	private RdfFormatNegotiator $negotiator;

	protected function setUp(): void {
		$this->negotiator = new RdfFormatNegotiator(registry: new RdfFormatRegistry());
	}

	private function request(?string $format, string $accept): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key) => $key === '_format' ? $format : null);
		$request->method('getHeader')->willReturnCallback(static fn (string $name) => $name === 'Accept' ? $accept : '');
		return $request;
	}

	/** @return array<string, array{string, RdfFormat}> */
	public static function everyTableRow(): array {
		return [
			'jsonld' => ['application/ld+json', RdfFormat::JsonLd],
			'turtle' => ['text/turtle', RdfFormat::Turtle],
			'ntriples' => ['application/n-triples', RdfFormat::NTriples],
			'nquads' => ['application/n-quads', RdfFormat::NQuads],
			'trig' => ['application/trig', RdfFormat::TriG],
			'rdfxml' => ['application/rdf+xml', RdfFormat::RdfXml],
		];
	}

	#[DataProvider('everyTableRow')]
	public function testEveryTableRowNegotiatesByAccept(string $mediaType, RdfFormat $format): void {
		$this->assertSame(expected: $format, actual: $this->negotiator->negotiate($this->request(format: null, accept: $mediaType)));
		$this->assertSame(expected: $format, actual: $this->negotiator->negotiate($this->request(format: $format->value, accept: '')));
		$this->assertSame(expected: $mediaType, actual: $format->mediaType());
	}

	/** @return array<string, array{string, RdfFormat}> */
	public static function aliases(): array {
		return [
			'ttl' => ['ttl', RdfFormat::Turtle],
			'nt' => ['nt', RdfFormat::NTriples],
			'nq' => ['nq', RdfFormat::NQuads],
			'rdf' => ['rdf', RdfFormat::RdfXml],
			'upper case key' => ['TURTLE', RdfFormat::Turtle],
		];
	}

	#[DataProvider('aliases')]
	public function testAliasesNameTheirFormat(string $key, RdfFormat $format): void {
		$this->assertSame(expected: $format, actual: $this->negotiator->negotiate($this->request(format: $key, accept: '')));
	}

	public function testFormatParameterWinsOverAccept(): void {
		$this->assertSame(expected: RdfFormat::NQuads, actual: $this->negotiator->negotiate($this->request(format: 'nquads', accept: 'text/turtle')));
	}

	public function testUnknownFormatKeyThrowsWithTheKnownKeys(): void {
		try {
			$this->negotiator->negotiate($this->request(format: 'csv', accept: 'text/turtle'));
			$this->fail(message: 'An unknown _format must throw.');
		} catch (UnknownRdfFormat $exception) {
			$this->assertSame(expected: 'csv', actual: $exception->key());
			$this->assertContains(needle: 'turtle', haystack: $exception->known());
			$this->assertContains(needle: 'ttl', haystack: $exception->known());
			$this->assertCount(expectedCount: 10, haystack: $exception->known());
		}
	}

	/** @return array<string, array{string}> */
	public static function plainJson(): array {
		return [
			'absent' => [''],
			'json' => ['application/json'],
			'wildcard' => ['*/*'],
			'only unsupported concrete types' => ['text/csv'],
			'json outweighs turtle' => ['application/json, text/turtle;q=0.5'],
			'json before jsonld at equal weight keeps header order' => ['application/json, application/ld+json'],
			'zero weight' => ['text/turtle;q=0'],
		];
	}

	#[DataProvider('plainJson')]
	public function testPlainJsonReturnsNull(string $accept): void {
		$this->assertNull(actual: $this->negotiator->negotiate($this->request(format: null, accept: $accept)));
		$this->assertNull(actual: $this->negotiator->negotiate($this->request(format: '', accept: $accept)));
	}

	public function testHighestWeightWins(): void {
		$this->assertSame(expected: RdfFormat::RdfXml, actual: $this->negotiator->fromAccept('text/turtle;q=0.4, application/rdf+xml;q=0.9, */*;q=0.1'));
	}

	public function testSpecificRangeBeatsWildcardAtEqualWeight(): void {
		$this->assertSame(expected: RdfFormat::Turtle, actual: $this->negotiator->fromAccept('*/*, text/turtle'));
	}

	public function testTableOrderBreaksTiesBetweenRdfTypes(): void {
		$this->assertSame(expected: RdfFormat::Turtle, actual: $this->negotiator->fromAccept('application/rdf+xml, application/trig, text/turtle'));
	}

	public function testMediaTypeParametersAndCaseAreIgnored(): void {
		$this->assertSame(expected: RdfFormat::Turtle, actual: $this->negotiator->fromAccept('Text/Turtle; charset=utf-8'));
	}

	public function testStreamingAndNamedGraphFollowTheTable(): void {
		$streams = array_values(array_filter(RdfFormat::cases(), static fn (RdfFormat $format): bool => $format->streams()));
		$graphs = array_values(array_filter(RdfFormat::cases(), static fn (RdfFormat $format): bool => $format->hasNamedGraph()));
		$this->assertSame(expected: [RdfFormat::Turtle, RdfFormat::NTriples, RdfFormat::NQuads, RdfFormat::TriG], actual: $streams);
		$this->assertSame(expected: [RdfFormat::NQuads, RdfFormat::TriG], actual: $graphs);
	}

	public function testPrefersJsonLdOnlyWhenJsonLdWins(): void {
		$negotiator = new RdfFormatNegotiator();
		$this->assertTrue(condition: $negotiator->prefersJsonLd('application/ld+json'));
		$this->assertTrue(condition: $negotiator->prefersJsonLd('text/turtle, application/ld+json'));
		$this->assertFalse(condition: $negotiator->prefersJsonLd('text/turtle'));
		$this->assertFalse(condition: $negotiator->prefersJsonLd('application/json, application/ld+json'));
		$this->assertFalse(condition: $negotiator->prefersJsonLd(''));
	}

	public function testRegistryLooksUpByKeyAndMediaType(): void {
		$registry = new RdfFormatRegistry();
		$this->assertSame(expected: RdfFormat::cases(), actual: $registry->all());
		$this->assertNull(actual: $registry->byKey('csv'));
		$this->assertNull(actual: $registry->byMediaType('application/json'));
		$this->assertSame(expected: RdfFormat::TriG, actual: $registry->byMediaType('APPLICATION/TRIG'));
	}
}
