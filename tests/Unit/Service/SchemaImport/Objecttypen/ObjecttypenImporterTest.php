<?php

/**
 * ObjecttypenImporter unit tests over a fake transport built from the Objecttypen v2 API shapes.
 *
 * Browse lists objecttypes with their versions, import maps the latest published version (or a
 * pinned one), a new published version moves upstream.version, and the token goes to the base
 * host only: a `next` link on another scheme, host or port is never followed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\CredentialHeaders;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchRequest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchResponse;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\GuardedFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectFollower;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenApi;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenCatalogue;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenDocuments;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenImporter;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypenMapping;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

/**
 * Browse, version choice, mapping and the token boundary of the Objecttypen adapter.
 */
class ObjecttypenImporterTest extends TestCase {

	private const BASE = 'https://ot.example.nl/api/v2';

	private const BOOM = '11111111-1111-4111-8111-111111111111';

	private const BANK = '22222222-2222-4222-8222-222222222222';

	/**
	 * Queued responses by URL, consumed in order.
	 *
	 * @var array<string, array<int, FetchResponse>>
	 */
	private array $responses = [];

	/**
	 * Every request the fake transport saw.
	 *
	 * @var array<int, array{url: string, headers: array<string, string>}>
	 */
	private array $requests = [];

	/**
	 * The subject.
	 *
	 * @var ObjecttypenImporter
	 */
	private ObjecttypenImporter $importer;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$test      = $this;
		$transport = new class($test) implements SchemaFetchTransport {

			/**
			 * @param ObjecttypenImporterTest $test The test holding the queue.
			 */
			public function __construct(private readonly ObjecttypenImporterTest $test) {
			}//end __construct()

			/**
			 * {@inheritDoc}
			 */
			public function send(FetchRequest $request): FetchResponse {
				return $this->test->answer($request->url, $request->headers);
			}//end send()

		};

		$data  = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$data): mixed {
			return ($data[$key] ?? null);
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$data): bool {
			$data[$key] = $value;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$store = $this->createMock(SchemaProviderStore::class);
		$store->method('secretFor')->willReturn('the-token');

		$guard   = new FetchUrlGuard(static function (string $url): void {
		});
		$fetcher = new SchemaDocumentFetcher(new RedirectFollower(new GuardedFetchTransport($transport, $guard), new CredentialHeaders($store)), $factory);
		$bound   = $this->createMock(BoundSchemaLookup::class);
		$api     = new ObjecttypenApi($fetcher);

		$this->importer = new ObjecttypenImporter(new ObjecttypenMapping($api, new ObjecttypenDocuments(new RefResolver(new RefUrl(), new RefHostPolicy($guard)), $bound)), new ObjecttypenCatalogue($api));
	}//end setUp()

	/**
	 * The fake transport's answer: the next queued response for the URL.
	 *
	 * @param string                $url     The URL.
	 * @param array<string, string> $headers The headers.
	 *
	 * @return FetchResponse The response.
	 */
	public function answer(string $url, array $headers): FetchResponse {
		$this->requests[] = ['url' => $url, 'headers' => $headers];
		$next = array_shift($this->responses[$url]);
		$this->assertNotNull($next, 'Unexpected request to ' . $url);

		return $next;
	}//end answer()

	/**
	 * Queue a JSON answer.
	 *
	 * @param string               $url  The URL.
	 * @param array<string, mixed> $body The body.
	 * @param int                  $status The status.
	 *
	 * @return void
	 */
	private function queue(string $url, array $body, int $status = 200): void {
		$this->responses[$url][] = new FetchResponse(['status' => $status, 'headers' => ['content-type' => 'application/json'], 'body' => json_encode($body)]);
	}//end queue()

	/**
	 * A custom Objecttypen provider.
	 *
	 * @param string $baseUrl The configured base URL.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function provider(string $baseUrl = 'https://ot.example.nl'): SchemaProvider {
		return new SchemaProvider(
			[
				'id' => 'ot',
				'preset' => null,
				'kind' => 'objecttypen-api',
				'dialect' => 'objecttypen',
				'title' => 'Zuiddrecht objecttypen',
				'enabled' => true,
				'config' => ['baseUrl' => $baseUrl],
				'license' => ['spdx' => 'EUPL-1.2'],
				'hasSecret' => true,
				'secretLabel' => 'Token',
			]
		);
	}//end provider()

	/**
	 * A version record as the API lists it.
	 *
	 * @param string $uuid    The objecttype UUID.
	 * @param int    $number  The version number.
	 * @param string $status  The status.
	 * @param string $naam    The property that makes the version recognisable.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function version(string $uuid, int $number, string $status, string $naam): array {
		return [
			'url' => self::BASE . '/objecttypes/' . $uuid . '/versions/' . $number,
			'version' => $number,
			'status' => $status,
			'jsonSchema' => [
				'type' => 'object',
				'properties' => [$naam => ['type' => 'string'], 'hoogte' => ['type' => 'integer']],
				'required' => [$naam],
			],
		];
	}//end version()

	/**
	 * Queue the objecttype record and its versions list (one request each).
	 *
	 * @param array<int, array<string, mixed>> $versions The versions.
	 *
	 * @return void
	 */
	private function queueBoom(array $versions): void {
		$this->queue(self::BASE . '/objecttypes/' . self::BOOM, ['uuid' => self::BOOM, 'name' => 'Boom', 'description' => 'Een boom in de openbare ruimte']);
		$this->queue(self::BASE . '/objecttypes/' . self::BOOM . '/versions', ['count' => count($versions), 'next' => null, 'results' => $versions]);
	}//end queueBoom()

	/**
	 * Scenario "Import an objecttype version": the latest published version is mapped, the title is the name.
	 *
	 * @return void
	 */
	public function testImportsLatestPublishedVersion(): void {
		$this->queueBoom(
			[
				$this->version(self::BOOM, 1, 'published', 'soort'),
				$this->version(self::BOOM, 2, 'published', 'boomsoort'),
				$this->version(self::BOOM, 3, 'draft', 'conceptveld'),
			]
		);

		$imported = $this->importer->import(new SourceReference($this->provider(), self::BOOM), ImportOptions::fromArray([]));

		$this->assertSame('Boom', $imported->title);
		$this->assertSame('Een boom in de openbare ruimte', $imported->description);
		$this->assertSame(['boomsoort', 'hoogte'], array_keys($imported->properties));
		$this->assertTrue($imported->properties['boomsoort']['required']);
		$this->assertArrayNotHasKey('required', $imported->properties['hoogte']);
		$this->assertSame('2', $imported->importSource['upstream']['version']);
		$this->assertSame(self::BASE . '/objecttypes/' . self::BOOM . '/versions/2', $imported->importSource['upstream']['url']);
		$this->assertSame(self::BOOM, $imported->importSource['reference']);
		$this->assertSame(['spdx' => 'EUPL-1.2'], $imported->license);
	}//end testImportsLatestPublishedVersion()

	/**
	 * A reference pinned with `@1` maps version 1, also when version 2 is published.
	 *
	 * @return void
	 */
	public function testPinnedVersionIsImported(): void {
		$this->queueBoom([$this->version(self::BOOM, 1, 'published', 'soort'), $this->version(self::BOOM, 2, 'published', 'boomsoort')]);

		$imported = $this->importer->import(new SourceReference($this->provider(), self::BOOM . '@1'), ImportOptions::fromArray([]));

		$this->assertSame('1', $imported->importSource['upstream']['version']);
		$this->assertArrayHasKey('soort', $imported->properties);
		$this->assertSame(self::BOOM . '@1', $imported->importSource['reference']);
	}//end testPinnedVersionIsImported()

	/**
	 * Scenario "Update follows a new version": a new published version 3 moves upstream.version.
	 *
	 * @return void
	 */
	public function testNewPublishedVersionMovesUpstreamVersion(): void {
		$this->queueBoom([$this->version(self::BOOM, 1, 'published', 'soort'), $this->version(self::BOOM, 2, 'published', 'boomsoort'), $this->version(self::BOOM, 3, 'published', 'kroonvorm')]);

		$imported = $this->importer->import(new SourceReference($this->provider(), self::BOOM), ImportOptions::fromArray([]));

		$this->assertSame('3', $imported->importSource['upstream']['version']);
		$this->assertArrayHasKey('kroonvorm', $imported->properties);
		$this->assertArrayNotHasKey('boomsoort', $imported->properties);
	}//end testNewPublishedVersionMovesUpstreamVersion()

	/**
	 * An objecttype with no published version cannot be imported unpinned: 404.
	 *
	 * @return void
	 */
	public function testNoPublishedVersionIsUnknownReference(): void {
		$this->queueBoom([$this->version(self::BOOM, 1, 'draft', 'soort')]);

		try {
			$this->importer->import(new SourceReference($this->provider(), self::BOOM), ImportOptions::fromArray([]));
			$this->fail('A draft-only objecttype must not import.');
		} catch (SchemaImportException $e) {
			$this->assertSame(404, $e->getHttpStatus());
		}
	}//end testNoPublishedVersionIsUnknownReference()

	/**
	 * A reference that is no UUID is a 422.
	 *
	 * @return void
	 */
	public function testMalformedReferenceIs422(): void {
		try {
			$this->importer->import(new SourceReference($this->provider(), 'boom'), ImportOptions::fromArray([]));
			$this->fail('Not a UUID.');
		} catch (SchemaImportException $e) {
			$this->assertSame(422, $e->getHttpStatus());
		}
	}//end testMalformedReferenceIs422()

	/**
	 * A missing objecttype is the fetcher's reference_not_found (404).
	 *
	 * @return void
	 */
	public function testMissingObjecttypeIsReferenceNotFound(): void {
		$this->queue(self::BASE . '/objecttypes/' . self::BOOM, ['detail' => 'Not found.'], 404);

		try {
			$this->importer->import(new SourceReference($this->provider(), self::BOOM), ImportOptions::fromArray([]));
			$this->fail('Missing objecttype.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('reference_not_found', $e->errorCode);
		}
	}//end testMissingObjecttypeIsReferenceNotFound()

	/**
	 * A property subset keeps the named properties and reports the unknown ones.
	 *
	 * @return void
	 */
	public function testPropertySubset(): void {
		$this->queueBoom([$this->version(self::BOOM, 1, 'published', 'soort')]);

		$imported = $this->importer->import(new SourceReference($this->provider(), self::BOOM), ImportOptions::fromArray(['propertySubset' => ['hoogte', 'bestaatniet']]));

		$this->assertSame(['hoogte'], array_keys($imported->properties));
		$this->assertSame(['bestaatniet'], $imported->unknownRequested());
	}//end testPropertySubset()

	/**
	 * Browse lists objecttypes with their versions, newest first, and the default one; the search filters by name.
	 *
	 * @return void
	 */
	public function testBrowseListsObjecttypesWithVersions(): void {
		$this->queue(self::BASE . '/objecttypes', ['count' => 2, 'next' => null, 'results' => [
			['uuid' => self::BOOM, 'name' => 'Boom', 'description' => 'Een boom'],
			['uuid' => self::BANK, 'name' => 'Bank', 'description' => 'Een zitplek'],
		]]);
		$this->queue(self::BASE . '/objecttypes/' . self::BOOM . '/versions', ['results' => [$this->version(self::BOOM, 1, 'published', 'a'), $this->version(self::BOOM, 2, 'published', 'b'), $this->version(self::BOOM, 3, 'draft', 'c')]]);

		$result = $this->importer->browse($this->provider(), BrowseQuery::fromArray(['q' => 'boom']));

		$this->assertCount(1, $result->items);
		$row = $result->items[0];
		$this->assertSame(self::BOOM, $row['id']);
		$this->assertSame('Boom', $row['label']);
		$this->assertSame(2, $row['latestPublished']);
		$this->assertSame([3, 2, 1], array_column($row['versions'], 'version'));
		$this->assertSame('draft', $row['versions'][0]['status']);
		$this->assertFalse($result->hasMore);
	}//end testBrowseListsObjecttypesWithVersions()

	/**
	 * The token is sent to the base host as `Authorization: Token`, and a `next` link on another scheme, host or port is never followed.
	 *
	 * @return void
	 */
	public function testTokenIsSentToTheBaseHostOnly(): void {
		$this->queue(self::BASE . '/objecttypes', ['count' => 1, 'next' => 'http://ot.example.nl/api/v2/objecttypes?page=2', 'results' => [['uuid' => self::BOOM, 'name' => 'Boom']]]);

		$probe = $this->importer->probe($this->provider());

		$this->assertTrue($probe->reachable);
		$this->assertCount(1, $this->requests);
		$this->assertSame('Token the-token', $this->requests[0]['headers']['Authorization']);
		$this->assertStringStartsWith('https://ot.example.nl/', $this->requests[0]['url']);
	}//end testTokenIsSentToTheBaseHostOnly()

	/**
	 * A `next` link on the base host is followed: the list is read to the end.
	 *
	 * @return void
	 */
	public function testPagedListIsReadToTheEnd(): void {
		$this->queue(self::BASE . '/objecttypes', ['count' => 2, 'next' => self::BASE . '/objecttypes?page=2', 'results' => [['uuid' => self::BOOM, 'name' => 'Boom']]]);
		$this->queue(self::BASE . '/objecttypes?page=2', ['count' => 2, 'next' => null, 'results' => [['uuid' => self::BANK, 'name' => 'Bank']]]);

		$probe = $this->importer->probe($this->provider());

		$this->assertSame(2, $probe->detail['objecttypes']);
		$this->assertCount(2, $this->requests);
	}//end testPagedListIsReadToTheEnd()

	/**
	 * A base URL that already ends in /api/v2 is not doubled; the probe names the API root.
	 *
	 * @return void
	 */
	public function testBaseUrlWithApiPathIsNotDoubled(): void {
		$this->queue(self::BASE . '/objecttypes', ['count' => 0, 'next' => null, 'results' => []]);

		$probe = $this->importer->probe($this->provider('https://ot.example.nl/api/v2/'));

		$this->assertTrue($probe->reachable);
		$this->assertSame(self::BASE, $probe->detail['apiRoot']);
	}//end testBaseUrlWithApiPathIsNotDoubled()

	/**
	 * An answer that is not JSON makes the probe unreachable with a sentence, not an exception.
	 *
	 * @return void
	 */
	public function testProbeOnNonJsonIsUnreachable(): void {
		$this->responses[self::BASE . '/objecttypes'][] = new FetchResponse(['status' => 200, 'headers' => ['content-type' => 'text/html'], 'body' => '<html>login</html>']);

		$probe = $this->importer->probe($this->provider());

		$this->assertFalse($probe->reachable);
		$this->assertStringContainsString('did not answer JSON', $probe->message);
	}//end testProbeOnNonJsonIsUnreachable()

	/**
	 * The provider-wide version is the list's ETag, else the number of objecttypes.
	 *
	 * @return void
	 */
	public function testUpstreamVersionUsesEtagThenCount(): void {
		$this->responses[self::BASE . '/objecttypes'][] = new FetchResponse(['status' => 200, 'headers' => ['etag' => '"abc"'], 'body' => json_encode(['count' => 5, 'results' => []])]);

		$version = $this->importer->upstreamVersion($this->provider());

		$this->assertSame('"abc"', $version->version);
		$this->assertSame('"abc"', $version->etag);
		$this->assertSame(self::BASE . '/objecttypes', $version->url);
	}//end testUpstreamVersionUsesEtagThenCount()

}//end class
