<?php

/**
 * ShapesSource: a shapes document fetched from a URL or a schema provider.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchedDocument;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;

/**
 * Fetches a shapes document through the schema import's safe fetcher (SSRF
 * guard, 8 MiB cap, provider credentials and caching), and records where it
 * came from: a provider's licence and release travel into the slice's
 * `source`. A URL without a provider is fetched as a bare URL source.
 *
 * The GGM release keeps its shapes in one file under the release's linked
 * data folder; `providerShapesUrl()` names it, so the GGM preset can attach
 * the shapes of the class it imported without the person typing the URL.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesSource
{

	/**
	 * The GGM shapes file in a release's linked data folder.
	 */
	private const GGM_SHAPES_FILE = 'Gemeentelijk Gegevensmodel Linked Data-shapes.ttl';

	/**
	 * The provider a URL without one is fetched through.
	 */
	private const BARE_PROVIDER = [
		'id' => 'url',
		'preset' => null,
		'kind' => 'url',
		'dialect' => 'rdf',
		'title' => 'URL',
		'enabled' => true,
		'config' => [],
		'license' => [],
	];

	/**
	 * Formats by content type.
	 */
	private const TYPES = ['text/turtle' => 'turtle', 'application/ld+json' => 'jsonld'];

	/**
	 * Formats by file extension.
	 */
	private const EXTENSIONS = ['ttl' => 'turtle', 'jsonld' => 'jsonld'];

	/**
	 * Constructor.
	 *
	 * @param SchemaDocumentFetcher $fetcher   The safe fetcher.
	 * @param SchemaProviderStore   $providers The configured schema providers.
	 */
	public function __construct(
		private readonly SchemaDocumentFetcher $fetcher,
		private readonly SchemaProviderStore $providers,
	) {
	}//end __construct()

	/**
	 * Fetch a shapes document by URL, through a provider when one is named.
	 *
	 * @param string               $url The document's URL.
	 * @param array<string, mixed> $via `provider` (whose credentials, licence and release apply) and `reference`, both optional.
	 *
	 * @return ShapesDocument The document with its source.
	 *
	 * @throws SchemaFetchException unsafe_url, provider_unreachable or document_too_large.
	 * @throws ShaclConfigurationException shacl_config_invalid for an unknown provider.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function fromUrl(string $url, array $via=[]): ShapesDocument {
		$providerId = ($via['provider'] ?? null);
		$provider   = $this->provider(providerId: $providerId);
		$fetched    = $this->fetcher->get(provider: $provider, url: $url);

		$source = ['kind' => 'url', 'url' => $fetched->url];
		if ($providerId !== null) {
			$source = self::providerSource(provider: $provider, where: ['url' => $fetched->url, 'reference' => ($via['reference'] ?? null)]);
		}

		return new ShapesDocument(body: $fetched->body, about: ['format' => self::formatOf(fetched: $fetched), 'source' => $source]);
	}//end fromUrl()

	/**
	 * Fetch the source document of an attached slice again, for a refresh.
	 *
	 * @param array<string, mixed> $slice The attached slice.
	 *
	 * @return ShapesDocument The document with its source, naming the slice in `shape`.
	 *
	 * @throws ShaclConfigurationException shapes_no_source_url when the slice came from no URL.
	 * @throws SchemaFetchException unsafe_url, provider_unreachable or document_too_large.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function forRefresh(array $slice): ShapesDocument {
		$source = ($slice['source'] ?? []);
		if (is_array($source) === false || is_string($source['url'] ?? null) === false || $source['url'] === '') {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_no_source_url',
				why: [
					'message' => 'This shapes slice was not attached from a URL, so it cannot be refreshed; attach the new file instead.',
					'detail' => ['shape' => ($slice['uuid'] ?? null)],
				]
			);
		}

		return $this->fromUrl(url: $source['url'], via: self::viaOf(source: $source))->with(about: ['shape' => ($slice['uuid'] ?? null)]);
	}//end forRefresh()

	/**
	 * The URL of a provider's shapes file, for a provider that publishes one.
	 *
	 * @param string $providerId The provider.
	 *
	 * @return string|null The URL, or null when the provider publishes no shapes file.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid for an unknown provider.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function providerShapesUrl(string $providerId): ?string {
		$provider = $this->provider(providerId: $providerId);
		$config   = $provider->config;
		if ($provider->kind !== 'ggm-release' || isset($config['repository'], $config['ref'], $config['linkedDataPath']) === false) {
			return null;
		}

		$path = implode('/', array_map('rawurlencode', explode('/', $config['linkedDataPath'].'/'.self::GGM_SHAPES_FILE)));

		return 'https://raw.githubusercontent.com/'.$config['repository'].'/'.rawurlencode((string) $config['ref']).'/'.$path;
	}//end providerShapesUrl()

	/**
	 * The provider and reference a slice's source was fetched through.
	 *
	 * @param array<string, mixed> $source The slice's source.
	 *
	 * @return array<string, string> `provider` and `reference`, when the source names them.
	 */
	private static function viaOf(array $source): array {
		if (($source['kind'] ?? null) !== 'provider') {
			return [];
		}

		return array_filter(['provider' => ($source['provider'] ?? null), 'reference' => ($source['reference'] ?? null)], 'is_string');
	}//end viaOf()

	/**
	 * The source record of a document fetched through a provider.
	 *
	 * @param SchemaProvider       $provider The provider.
	 * @param array<string, mixed> $where    The fetched `url` and the `reference`.
	 *
	 * @return array<string, mixed> The source, without empty entries.
	 */
	private static function providerSource(SchemaProvider $provider, array $where): array {
		$source = [
			'kind' => 'provider',
			'provider' => $provider->id,
			'reference' => $where['reference'],
			'url' => $where['url'],
			'version' => ($provider->config['release'] ?? $provider->config['ref'] ?? null),
			'license' => $provider->license,
		];

		return array_filter($source, static fn (mixed $value): bool => $value !== null && $value !== []);
	}//end providerSource()

	/**
	 * The named provider, or a bare one for a plain URL.
	 *
	 * @param string|null $providerId The provider.
	 *
	 * @return SchemaProvider The provider.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid for an unknown provider.
	 */
	private function provider(?string $providerId): SchemaProvider {
		if ($providerId === null) {
			return new SchemaProvider(record: self::BARE_PROVIDER);
		}

		$provider = $this->providers->get(id: $providerId);
		if ($provider === null) {
			throw new ShaclConfigurationException(
				errorCode: 'shacl_config_invalid',
				why: ['message' => 'There is no schema provider '.$providerId.'.', 'detail' => ['key' => 'provider', 'provider' => $providerId]]
			);
		}

		return $provider;
	}//end provider()

	/**
	 * The document's format from its content type, else its file extension.
	 *
	 * @param FetchedDocument $fetched The fetched document.
	 *
	 * @return string `turtle`, `jsonld` or `auto`.
	 */
	private static function formatOf(FetchedDocument $fetched): string {
		$type      = strtolower(trim(explode(';', (string) $fetched->contentType)[0]));
		$extension = strtolower(pathinfo((string) parse_url($fetched->url, PHP_URL_PATH), PATHINFO_EXTENSION));

		return (self::TYPES[$type] ?? self::EXTENSIONS[$extension] ?? 'auto');
	}//end formatOf()
}//end class
