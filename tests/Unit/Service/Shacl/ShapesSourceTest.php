<?php

/**
 * ShapesSourceTest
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
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\Shacl\ShapesSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A shapes URL is fetched through the safe fetcher, and a provider's licence
 * and release travel into the slice source (shacl-validation REQ-SHV-001).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Shacl\ShapesDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
class ShapesSourceTest extends TestCase
{

	private const GGM_URL = 'https://raw.githubusercontent.com/Gemeente-Delft/Gemeentelijk-Gegevensmodel/v3.0.0/v3.0.0/linked%20data/Gemeentelijk%20Gegevensmodel%20Linked%20Data-shapes.ttl';

	/**
	 * The providers the fetcher was asked to fetch through, by URL.
	 *
	 * @var array<string, SchemaProvider>
	 */
	private array $fetchedThrough = [];

	/**
	 * The source over a fetcher that answers every URL with a small Turtle body.
	 *
	 * @param string|null $contentType The answer's content type.
	 *
	 * @return ShapesSource The subject.
	 */
	private function source(?string $contentType='text/turtle'): ShapesSource {
		$fetcher = $this->createMock(originalClassName: SchemaDocumentFetcher::class);
		$fetcher->method('get')->willReturnCallback(
			function (SchemaProvider $provider, string $url) use ($contentType): FetchedDocument {
				$this->fetchedThrough[$url] = $provider;
				return new FetchedDocument(record: ['url' => $url, 'body' => '# shapes', 'contentType' => $contentType, 'etag' => null, 'lastModified' => null, 'source' => 'live']);
			}
		);

		$store = $this->createMock(originalClassName: SchemaProviderStore::class);
		$store->method('get')->willReturnCallback(static fn (string $id): ?SchemaProvider => (new SchemaProviderPresets())->get(id: $id));

		return new ShapesSource(fetcher: $fetcher, providers: $store);
	}//end source()

	/**
	 * The GGM shapes URL fetched through the GGM provider carries its release and licence.
	 *
	 * @return void
	 */
	public function testTheGgmShapesCarryTheProvidersReleaseAndLicence(): void {
		$document = $this->source()->fromUrl(url: self::GGM_URL, via: ['provider' => 'ggm', 'reference' => 'v3.0.0#Nummeraanduiding']);

		$this->assertSame(expected: 'ggm', actual: $this->fetchedThrough[self::GGM_URL]->id, message: 'fetched with the provider\'s credentials and host rules');
		$this->assertSame(expected: 'turtle', actual: $document->format);
		$this->assertSame(expected: '# shapes', actual: $document->body);
		$this->assertSame(expected: 'provider', actual: $document->source['kind']);
		$this->assertSame(expected: 'ggm', actual: $document->source['provider']);
		$this->assertSame(expected: 'v3.0.0#Nummeraanduiding', actual: $document->source['reference']);
		$this->assertSame(expected: self::GGM_URL, actual: $document->source['url']);
		$this->assertSame(expected: 'v3.0.0', actual: $document->source['version']);
		$this->assertSame(expected: 'EUPL-1.2', actual: $document->source['license']['spdx']);
	}//end testTheGgmShapesCarryTheProvidersReleaseAndLicence()

	/**
	 * A plain URL is a url source with nothing else, and JSON-LD is recognised by its content type.
	 *
	 * @return void
	 */
	public function testAPlainUrlIsAUrlSource(): void {
		$document = $this->source(contentType: 'application/ld+json; charset=utf-8')->fromUrl(url: 'https://example.org/shapes');

		$this->assertSame(expected: ['kind' => 'url', 'url' => 'https://example.org/shapes'], actual: $document->source);
		$this->assertSame(expected: 'jsonld', actual: $document->format);
		$this->assertSame(expected: 'url', actual: $this->fetchedThrough['https://example.org/shapes']->id);
	}//end testAPlainUrlIsAUrlSource()

	/**
	 * An unknown provider is refused before anything is fetched.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderIsRefused(): void {
		try {
			$this->source()->fromUrl(url: 'https://example.org/shapes.ttl', via: ['provider' => 'nope']);
			$this->fail(message: 'An unknown provider was used.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame(expected: 'shacl_config_invalid', actual: $refusal->getErrorCode());
			$this->assertSame(expected: 'provider', actual: $refusal->getDetail()['key']);
		}

		$this->assertSame(expected: [], actual: $this->fetchedThrough);
	}//end testAnUnknownProviderIsRefused()

	/**
	 * A refresh fetches the slice's own URL through its own provider.
	 *
	 * @return void
	 */
	public function testARefreshFetchesTheSlicesSourceAgain(): void {
		$slice = ['uuid' => 'a', 'source' => ['kind' => 'provider', 'provider' => 'ggm', 'reference' => 'v3.0.0#Nummeraanduiding', 'url' => self::GGM_URL]];

		$document = $this->source()->forRefresh(slice: $slice);

		$this->assertSame(expected: 'ggm', actual: $this->fetchedThrough[self::GGM_URL]->id);
		$this->assertSame(expected: 'v3.0.0#Nummeraanduiding', actual: $document->source['reference']);
		$this->assertSame(expected: 'a', actual: $document->shape, message: 'the refreshed document names its slice');
	}//end testARefreshFetchesTheSlicesSourceAgain()

	/**
	 * A slice that came from an upload has no URL to refresh from.
	 *
	 * @return void
	 */
	public function testASliceWithoutAUrlCannotBeRefreshed(): void {
		try {
			$this->source()->forRefresh(slice: ['uuid' => 'b', 'source' => ['kind' => 'upload']]);
			$this->fail(message: 'A slice without a URL was refreshed.');
		} catch (ShaclConfigurationException $refusal) {
			$this->assertSame(expected: 'shapes_no_source_url', actual: $refusal->getErrorCode());
			$this->assertSame(expected: ['shape' => 'b'], actual: $refusal->getDetail());
		}

		$this->assertSame(expected: [], actual: $this->fetchedThrough);
	}//end testASliceWithoutAUrlCannotBeRefreshed()

	/**
	 * The GGM provider names its release's shapes file; a provider without one names none.
	 *
	 * @return void
	 */
	public function testTheGgmProviderNamesItsShapesFile(): void {
		$this->assertSame(expected: self::GGM_URL, actual: $this->source()->providerShapesUrl(providerId: 'ggm'));
		$this->assertNull(actual: $this->source()->providerShapesUrl(providerId: 'schemaorg'));
	}//end testTheGgmProviderNamesItsShapesFile()
}//end class
