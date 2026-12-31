<?php

/**
 * Unit tests for the schema import fixture transport, its manifest, the
 * stubbed name lookup and the binding behind OPENREGISTER_SCHEMA_IMPORT_FIXTURES.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\CredentialHeaders;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchRequest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchResponse;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FixtureAddressGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FixtureFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FixtureManifest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\GuardedFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectFollower;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchBinding;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\GithubTreeListing;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\SchemaDocumentMapper;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenApi;
use OCA\OpenRegister\Service\SchemaImport\OpenApi\OpenApiImporter;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The fixtures answer like the network, and the real guard still refuses
 * what it refuses on the network.
 */
class SchemaImportFixturesTest extends TestCase {

	/**
	 * The checked-in fixture directory.
	 */
	private const FIXTURES = __DIR__ . '/../../../../fixtures/schema-import/upstream';

	/**
	 * The environment variable's value before the test.
	 *
	 * @var string|false
	 */
	private string|false $previousEnv = false;

	/**
	 * Remember the environment variable.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->previousEnv = getenv(SchemaFetchBinding::FIXTURES_ENV);
	}//end setUp()

	/**
	 * Put the environment variable back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->previousEnv === false) {
			putenv(SchemaFetchBinding::FIXTURES_ENV);
			return;
		}

		putenv(SchemaFetchBinding::FIXTURES_ENV . '=' . $this->previousEnv);
	}//end tearDown()

	/**
	 * A fetcher over the checked-in fixtures, wired as the binding wires it.
	 *
	 * @return SchemaDocumentFetcher The fetcher.
	 */
	private function fetcher(): SchemaDocumentFetcher {
		$manifest  = FixtureManifest::load(self::FIXTURES);
		$transport = SchemaFetchBinding::transport($manifest, static function (): SchemaFetchTransport {
			throw new RuntimeException('The HTTP transport must not be built in a fixture run.');
		});

		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturn(null);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$store = $this->createMock(originalClassName: SchemaProviderStore::class);
		$store->method('secretFor')->willReturn(null);

		return new SchemaDocumentFetcher(
			follower: new RedirectFollower(
				transport: new GuardedFetchTransport(transport: $transport, urlGuard: SchemaFetchBinding::guard($manifest)),
				credentials: new CredentialHeaders(providers: $store)
			),
			cacheFactory: $factory
		);
	}//end fetcher()

	/**
	 * A provider without a credential, on the fixture host.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function provider(): SchemaProvider {
		return new SchemaProvider(
			record: [
				'id' => 'fixture',
				'preset' => null,
				'kind' => 'json-schema-url',
				'dialect' => 'json-schema',
				'title' => 'Fixture',
				'enabled' => true,
				'config' => ['baseUrl' => 'https://schemas.example.org/'],
				'license' => [],
				'hasSecret' => false,
				'secretLabel' => '',
			]
		);
	}//end provider()

	/**
	 * The error code the fetch of a URL fails with.
	 *
	 * @param string $url The URL.
	 *
	 * @return SchemaFetchException The refusal.
	 */
	private function refusalOf(string $url): SchemaFetchException {
		try {
			$this->fetcher()->get($this->provider(), $url);
		} catch (SchemaFetchException $e) {
			return $e;
		}

		self::fail(message: 'The fetch of ' . $url . ' was not refused.');
	}//end refusalOf()

	/**
	 * Without the environment variable no manifest is read and the HTTP transport is bound.
	 *
	 * @return void
	 */
	public function testWithoutTheEnvironmentVariableTheHttpTransportIsBound(): void {
		putenv(SchemaFetchBinding::FIXTURES_ENV);
		$this->assertNull(actual: SchemaFetchBinding::manifest());

		$http = $this->createMock(originalClassName: SchemaFetchTransport::class);
		$this->assertSame(expected: $http, actual: SchemaFetchBinding::transport(SchemaFetchBinding::manifest(), static fn (): SchemaFetchTransport => $http));

		putenv(SchemaFetchBinding::FIXTURES_ENV . '=');
		$this->assertNull(actual: SchemaFetchBinding::manifest(), message: 'An empty value is unset, not the current directory.');
	}//end testWithoutTheEnvironmentVariableTheHttpTransportIsBound()

	/**
	 * Without the environment variable the guard is the plain one: it refuses a private literal address.
	 *
	 * @return void
	 */
	public function testWithoutTheEnvironmentVariableTheGuardIsSafeFetchUrl(): void {
		try {
			SchemaFetchBinding::guard(null)->assertSafe('http://10.0.0.1/schema.json');
			$this->fail(message: 'A private address must be refused.');
		} catch (SchemaFetchException $e) {
			$this->assertSame(expected: 'unsafe_url', actual: $e->errorCode);
		}
	}//end testWithoutTheEnvironmentVariableTheGuardIsSafeFetchUrl()

	/**
	 * With the environment variable set the fixture transport is bound and the HTTP transport is never built.
	 *
	 * @return void
	 */
	public function testWithTheEnvironmentVariableTheFixtureTransportIsBound(): void {
		putenv(SchemaFetchBinding::FIXTURES_ENV . '=' . self::FIXTURES);
		$manifest = SchemaFetchBinding::manifest();
		$this->assertInstanceOf(expected: FixtureManifest::class, actual: $manifest);

		$transport = SchemaFetchBinding::transport($manifest, static function (): SchemaFetchTransport {
			throw new RuntimeException('The HTTP transport must not be built.');
		});
		$this->assertInstanceOf(expected: FixtureFetchTransport::class, actual: $transport);
	}//end testWithTheEnvironmentVariableTheFixtureTransportIsBound()

	/**
	 * A directory without a manifest fails loudly instead of falling back to the network.
	 *
	 * @return void
	 */
	public function testADirectoryWithoutAManifestIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		FixtureManifest::load(sys_get_temp_dir() . '/no-such-fixture-dir-' . bin2hex(random_bytes(4)));
	}//end testADirectoryWithoutAManifestIsRefused()

	/**
	 * A manifest entry answers with its status, lower-cased headers and file body.
	 *
	 * @return void
	 */
	public function testAnEntryAnswersWithItsStatusHeadersAndFile(): void {
		$response = (new FixtureFetchTransport(manifest: FixtureManifest::load(self::FIXTURES)))->send(
			new FetchRequest(record: ['url' => 'https://schemas.example.org/person.json', 'headers' => [], 'maxBytes' => 1048576])
		);

		$this->assertSame(expected: 200, actual: $response->status);
		$this->assertSame(expected: 'application/schema+json', actual: $response->headers['content-type']);
		$this->assertSame(expected: 'Person', actual: json_decode($response->body, true)['title']);
	}//end testAnEntryAnswersWithItsStatusHeadersAndFile()

	/**
	 * The body is cut one byte past the cap, as the HTTP transport cuts it.
	 *
	 * @return void
	 */
	public function testTheBodyIsCutOneBytePastTheCap(): void {
		$response = (new FixtureFetchTransport(manifest: FixtureManifest::load(self::FIXTURES)))->send(
			new FetchRequest(record: ['url' => 'https://schemas.example.org/person.json', 'headers' => [], 'maxBytes' => 10])
		);

		$this->assertSame(expected: 11, actual: strlen($response->body));
	}//end testTheBodyIsCutOneBytePastTheCap()

	/**
	 * A 304 entry passes through with an empty body.
	 *
	 * @return void
	 */
	public function testA304EntryPassesThrough(): void {
		$response = (new FixtureFetchTransport(manifest: FixtureManifest::load(self::FIXTURES)))->send(
			new FetchRequest(record: ['url' => 'https://schemas.example.org/unchanged.json', 'headers' => [], 'maxBytes' => 1024])
		);

		$this->assertSame(expected: 304, actual: $response->status);
		$this->assertSame(expected: '', actual: $response->body);
		$this->assertSame(expected: '"person-v1"', actual: $response->headers['etag']);
	}//end testA304EntryPassesThrough()

	/**
	 * A URL without an entry is a transport failure, never a silent empty answer.
	 *
	 * @return void
	 */
	public function testAUrlWithoutAnEntryIsATransportFailure(): void {
		$this->expectException(exception: RuntimeException::class);
		(new FixtureFetchTransport(manifest: FixtureManifest::load(self::FIXTURES)))->send(
			new FetchRequest(record: ['url' => 'https://schemas.example.org/missing.json', 'headers' => [], 'maxBytes' => 1024])
		);
	}//end testAUrlWithoutAnEntryIsATransportFailure()

	/**
	 * A manifest file outside the fixture directory is refused.
	 *
	 * @return void
	 */
	public function testAFileOutsideTheDirectoryIsRefused(): void {
		$dir = sys_get_temp_dir() . '/schema-fixture-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents($dir . '/manifest.json', json_encode(['responses' => ['https://a.example.org/x' => ['file' => '../etc/passwd']]]));

		try {
			$this->expectException(exception: InvalidArgumentException::class);
			FixtureManifest::load($dir)->response('https://a.example.org/x');
		} finally {
			unlink($dir . '/manifest.json');
			rmdir($dir);
		}
	}//end testAFileOutsideTheDirectoryIsRefused()

	/**
	 * A manifest file that is a symlink to a file outside the fixture directory is refused.
	 *
	 * @return void
	 */
	public function testASymlinkOutsideTheDirectoryIsRefused(): void {
		$dir     = sys_get_temp_dir() . '/schema-fixture-' . bin2hex(random_bytes(4));
		$outside = $dir . '-outside.json';
		mkdir($dir);
		file_put_contents($outside, '{"secret":true}');
		if (@symlink($outside, $dir . '/doc.json') === false) {
			unlink($outside);
			rmdir($dir);
			$this->markTestSkipped(message: 'This filesystem does not allow symlinks.');
		}
		file_put_contents($dir . '/manifest.json', json_encode(['responses' => ['https://a.example.org/x' => ['file' => 'doc.json']]]));

		try {
			$this->expectException(exception: InvalidArgumentException::class);
			$this->expectExceptionMessage(message: 'must be inside the fixture directory: doc.json');
			FixtureManifest::load($dir)->response('https://a.example.org/x');
		} finally {
			unlink($dir . '/doc.json');
			unlink($dir . '/manifest.json');
			unlink($outside);
			rmdir($dir);
		}
	}//end testASymlinkOutsideTheDirectoryIsRefused()

	/**
	 * A manifest file that is a symlink to another file inside the fixture directory is read.
	 *
	 * @return void
	 */
	public function testASymlinkInsideTheDirectoryIsRead(): void {
		$dir = sys_get_temp_dir() . '/schema-fixture-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents($dir . '/real.json', '{"ok":true}');
		if (@symlink($dir . '/real.json', $dir . '/doc.json') === false) {
			unlink($dir . '/real.json');
			rmdir($dir);
			$this->markTestSkipped(message: 'This filesystem does not allow symlinks.');
		}
		file_put_contents($dir . '/manifest.json', json_encode(['responses' => ['https://a.example.org/x' => ['file' => 'doc.json']]]));

		try {
			$response = FixtureManifest::load($dir)->response('https://a.example.org/x');
			$this->assertSame(expected: '{"ok":true}', actual: $response['body'] ?? null);
		} finally {
			unlink($dir . '/doc.json');
			unlink($dir . '/real.json');
			unlink($dir . '/manifest.json');
			rmdir($dir);
		}
	}//end testASymlinkInsideTheDirectoryIsRead()

	/**
	 * The stubbed lookup answers the listed addresses, case-insensitively, and nothing for an unlisted host.
	 *
	 * @return void
	 */
	public function testTheLookupComesFromTheManifest(): void {
		$guard = new FixtureAddressGuard(manifest: FixtureManifest::load(self::FIXTURES));

		$this->assertSame(expected: ['93.184.215.14'], actual: $guard->addressesOf('Schemas.Example.org'));
		$this->assertSame(expected: [], actual: $guard->addressesOf('unknown-host.example.org'));
		$this->assertSame(expected: ['8.8.8.8'], actual: $guard->addressesOf('8.8.8.8'), message: 'A literal address is not looked up.');
		$this->assertTrue(condition: $guard->isInternal('10.20.30.40'), message: 'Classifying an address stays the real guard\'s.');
	}//end testTheLookupComesFromTheManifest()

	/**
	 * A public fixture document is fetched live through the real guard.
	 *
	 * @return void
	 */
	public function testAPublicDocumentIsFetched(): void {
		$document = $this->fetcher()->get($this->provider(), 'https://schemas.example.org/person.json');

		$this->assertSame(expected: 'live', actual: $document->source);
		$this->assertSame(expected: 'Person', actual: json_decode($document->body, true)['title']);
	}//end testAPublicDocumentIsFetched()

	/**
	 * A redirect to a public address is followed.
	 *
	 * @return void
	 */
	public function testARedirectToAPublicAddressIsFollowed(): void {
		$document = $this->fetcher()->get($this->provider(), 'https://schemas.example.org/moved.json');

		$this->assertSame(expected: 'Person', actual: json_decode($document->body, true)['title']);
	}//end testARedirectToAPublicAddressIsFollowed()

	/**
	 * The refusals match the network's: private host, redirect to a private host or to the metadata
	 * address, a host with one private address, an unresolvable host, a 404 and a GitHub rate limit.
	 *
	 * @return void
	 */
	public function testTheRealGuardAndFetcherRefuseAsOnTheNetwork(): void {
		$this->assertSame(expected: 'unsafe_url', actual: $this->refusalOf(url: 'https://intranet.example.org/secret.json')->errorCode);
		$this->assertSame(expected: 'unsafe_url', actual: $this->refusalOf(url: 'https://schemas.example.org/to-intranet.json')->errorCode);
		$this->assertSame(expected: 'unsafe_url', actual: $this->refusalOf(url: 'https://schemas.example.org/to-metadata.json')->errorCode);
		$this->assertSame(expected: 'unsafe_url', actual: $this->refusalOf(url: 'https://mixed.example.org/schema.json')->errorCode);

		$unresolved = $this->refusalOf(url: 'https://unknown-host.example.org/schema.json');
		$this->assertSame(expected: 'host_unresolved', actual: $unresolved->errorCode);
		$this->assertSame(expected: 502, actual: $unresolved->httpStatus);

		$this->assertSame(expected: 'reference_not_found', actual: $this->refusalOf(url: 'https://schemas.example.org/gone.json')->errorCode);

		$limited = $this->refusalOf(url: 'https://schemas.example.org/rate-limited.json');
		$this->assertSame(expected: 'provider_unreachable', actual: $limited->errorCode);
		$this->assertStringContainsString(needle: 'GitHub token', haystack: $limited->getMessage());

		$this->assertSame(expected: 'provider_unreachable', actual: $this->refusalOf(url: 'https://schemas.example.org/missing.json')->errorCode);
	}//end testTheRealGuardAndFetcherRefuseAsOnTheNetwork()

	/**
	 * The DON preset lists, versions and fetches its schemas from the fixtures.
	 *
	 * @return void
	 */
	public function testTheDonPresetReadsItsFixtures(): void {
		$presets  = json_decode((string) file_get_contents(__DIR__ . '/../../../../../lib/Service/SchemaImport/Provider/schema-provider-presets.json'), true);
		$don      = new SchemaProvider(record: $presets['don'] + ['hasSecret' => false]);
		$listing  = new GithubTreeListing(fetcher: $this->fetcher());

		$files = $listing->files($don);
		$this->assertSame(expected: ['don/api.json', 'don/apilifecycle.json', 'don/contact.json', 'don/link.json', 'don/organisation.json', 'don/problem.json', 'don/repository.json'], actual: $files);
		$this->assertSame(expected: '9b2c4e1f0a6d3b8c7e5f4a2d1c0b9e8f7a6d5c4b', actual: $listing->version($don)->commit);

		foreach ($files as $file) {
			$document = $this->fetcher()->get($don, $listing->urlOf($don, $file));
			$this->assertSame(expected: 'object', actual: json_decode($document->body, true)['type'], message: $file);
		}
	}//end testTheDonPresetReadsItsFixtures()

	/**
	 * An Objecttypen API is listed over its pages, and a `next` link to another host is not followed.
	 *
	 * @return void
	 */
	public function testTheObjecttypenApiReadsItsFixtures(): void {
		$provider = new SchemaProvider(
			record: [
				'id' => 'objecttypen-fixture',
				'preset' => null,
				'kind' => 'objecttypen-api',
				'dialect' => 'json-schema',
				'title' => 'Objecttypen fixture',
				'enabled' => true,
				'config' => ['baseUrl' => 'https://objecttypen.example.org'],
				'license' => [],
				'hasSecret' => false,
				'secretLabel' => '',
			]
		);
		$api      = new ObjecttypenApi(fetcher: $this->fetcher());

		$listing = $api->objecttypes(provider: $provider);
		$this->assertSame(expected: ['Boom', 'Lantaarnpaal'], actual: array_column($listing['items'], 'name'));
		$this->assertSame(expected: 2, actual: $listing['count']);
		$this->assertSame(expected: '"objecttypes-v1"', actual: $listing['etag']);

		$uuid = '0b6f3c1e-2a4d-4f6b-9c1e-7d8a9b0c1d2e';
		$this->assertSame(expected: 'Bomen', actual: $api->objecttype(provider: $provider, uuid: $uuid)['namePlural']);

		$versions = $api->versions(provider: $provider, uuid: $uuid);
		$this->assertCount(expectedCount: 1, haystack: $versions);
		$this->assertSame(expected: ['soort'], actual: $versions[0]['jsonSchema']['required']);
	}//end testTheObjecttypenApiReadsItsFixtures()

	/**
	 * An OpenAPI document in YAML is fetched from the fixtures and lists its object components.
	 *
	 * @return void
	 */
	public function testAnOpenApiDocumentIsReadFromTheFixtures(): void {
		$provider = SchemaProvider::fromArray(
			[
				'id' => 'openapi-fixture',
				'kind' => 'openapi-document',
				'title' => 'OpenAPI fixture',
				'config' => ['url' => 'https://api.fixture.example.org/openapi.yaml'],
			]
		);
		$bound    = new class implements BoundSchemaLookup {

			/**
			 * No upstream URL is bound to a register schema here.
			 *
			 * @param string $url The upstream URL.
			 *
			 * @return string|null Always null.
			 */
			public function slugForUpstreamUrl(string $url): ?string {
				return null;
			}//end slugForUpstreamUrl()
		};
		$hosts    = new RefHostPolicy(guard: SchemaFetchBinding::guard(FixtureManifest::load(self::FIXTURES)));
		$mapper   = new SchemaDocumentMapper(resolver: new RefResolver(urls: new RefUrl(), hosts: $hosts), bound: $bound);
		$importer = new OpenApiImporter(fetcher: $this->fetcher(), mapper: $mapper);

		$result = $importer->browse(provider: $provider, query: BrowseQuery::fromArray([]));
		$this->assertSame(expected: ['Case', 'Status'], actual: array_column($result->items, 'label'));
		$this->assertSame(expected: '"openapi-v1.2.0"', actual: $result->upstreamVersion->etag);
	}//end testAnOpenApiDocumentIsReadFromTheFixtures()

}//end class
