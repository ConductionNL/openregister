<?php

/**
 * Unit test for fetching SHACL shapes over the checked-in schema import fixtures: the GGM
 * release's shapes file and a plain Turtle shapes document, read through the real guarded fetcher
 * with the fixture transport in place of the network.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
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

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Service\SchemaImport\Fetch\CredentialHeaders;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FixtureManifest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\GuardedFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectFollower;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchBinding;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\Shacl\ShapesParser;
use OCA\OpenRegister\Service\Shacl\ShapesSource;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The GGM preset's shapes URL is answered from the fixtures with provider provenance, and a
 * Turtle shapes document is read and parsed into its node shapes.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
class ShapesSourceFixturesTest extends TestCase {

	/**
	 * The checked-in upstream fixtures.
	 */
	private const FIXTURES = __DIR__ . '/../../../fixtures/schema-import/upstream';

	/**
	 * The SHACL namespace.
	 */
	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * The shapes source over the fixtures, with the bundled presets as its providers.
	 *
	 * @return ShapesSource The subject.
	 */
	private function source(): ShapesSource {
		$manifest  = FixtureManifest::load(self::FIXTURES);
		$transport = SchemaFetchBinding::transport($manifest, static function (): SchemaFetchTransport {
			throw new RuntimeException('The HTTP transport must not be built in a fixture run.');
		});

		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturn(null);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$presets = new SchemaProviderPresets();
		$store   = $this->createMock(originalClassName: SchemaProviderStore::class);
		$store->method('secretFor')->willReturn(null);
		$store->method('get')->willReturnCallback(static fn (string $id) => $presets->get($id));

		$fetcher = new SchemaDocumentFetcher(
			follower: new RedirectFollower(
				transport: new GuardedFetchTransport(transport: $transport, urlGuard: SchemaFetchBinding::guard($manifest)),
				credentials: new CredentialHeaders(providers: $store)
			),
			cacheFactory: $factory
		);

		return new ShapesSource(fetcher: $fetcher, providers: $store);
	}//end source()

	/**
	 * The node shapes of a parsed shapes document, by IRI, with their target class.
	 *
	 * @param \OCA\OpenRegister\Service\Shacl\ShapesDocument $document The document.
	 *
	 * @return array<string, string> The target class by shape IRI.
	 */
	private static function targets(\OCA\OpenRegister\Service\Shacl\ShapesDocument $document): array {
		$graph   = (new ShapesParser(parser: new RdfDocumentParser()))->parse(document: $document);
		$targets = [];
		foreach ($graph->allOfType('<' . self::SH . 'NodeShape>') as $shape) {
			$targets[$shape->getUri()] = $shape->get('<' . self::SH . 'targetClass>')->getUri();
		}

		ksort($targets);
		return $targets;
	}//end targets()

	/**
	 * The GGM preset's shapes file is fetched from the fixtures: Turtle by its extension although
	 * GitHub serves it as text/plain, with the provider, its release and the fetched URL as source.
	 *
	 * @return void
	 */
	public function testTheGgmShapesAreReadFromTheFixtures(): void {
		$source = $this->source();
		$url    = $source->providerShapesUrl(providerId: 'ggm');
		$this->assertNotNull(actual: $url);

		$document = $source->fromUrl(url: $url, via: ['provider' => 'ggm', 'reference' => 'Zaak']);

		$this->assertSame(expected: 'turtle', actual: $document->format);
		$this->assertSame(expected: 'provider', actual: $document->source['kind']);
		$this->assertSame(expected: 'ggm', actual: $document->source['provider']);
		$this->assertSame(expected: 'Zaak', actual: $document->source['reference']);
		$this->assertSame(expected: 'v3.0.0', actual: $document->source['version']);
		$this->assertSame(expected: $url, actual: $document->source['url']);
		$this->assertSame(
			expected: [
				'https://data.gemeentelijkgegevensmodel.nl/def/IngeschrevenPersoonShape' => 'https://data.gemeentelijkgegevensmodel.nl/def/IngeschrevenPersoon',
				'https://data.gemeentelijkgegevensmodel.nl/def/ZaakShape' => 'https://data.gemeentelijkgegevensmodel.nl/def/Zaak',
			],
			actual: self::targets(document: $document)
		);
	}//end testTheGgmShapesAreReadFromTheFixtures()

	/**
	 * A Turtle shapes document attached by URL is read by its text/turtle content type and keeps
	 * the URL as its source.
	 *
	 * @return void
	 */
	public function testATurtleShapesDocumentIsReadByItsContentType(): void {
		$document = $this->source()->fromUrl(url: 'https://vocab.fixture.example.org/shapes');

		$this->assertSame(expected: 'turtle', actual: $document->format);
		$this->assertSame(expected: ['kind' => 'url', 'url' => 'https://vocab.fixture.example.org/shapes'], actual: $document->source);
		$this->assertSame(
			expected: ['https://vocab.fixture.example.org/def/BookShape' => 'https://vocab.fixture.example.org/def/Book'],
			actual: self::targets(document: $document)
		);
	}//end testATurtleShapesDocumentIsReadByItsContentType()

}//end class
