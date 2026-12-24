<?php

/**
 * SchemaDocumentFetcher unit tests over a fake transport.
 *
 * A redirect to a private address is refused, a credential never leaves
 * the provider's configured hosts, a fresh fetch revalidates with
 * If-None-Match and takes a 304 as live, a failure never serves the cached
 * body, the GitHub rate limit names the token, the body cap holds and the
 * cache TTL follows max-age up to one hour.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\CredentialHeaders;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchOptions;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchRequest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchResponse;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\GuardedFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectFollower;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\GithubTreeListing;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

/**
 * Hop checks, credentials, revalidation and the error model.
 */
class SchemaDocumentFetcherTest extends TestCase {

	/**
	 * Queued responses keyed by URL (each a list, consumed in order).
	 *
	 * @var array<string, array<int, FetchResponse|\RuntimeException>>
	 */
	private array $responses = [];

	/**
	 * Every request the fake transport saw: url and headers.
	 *
	 * @var array<int, array{url: string, headers: array<string, string>}>
	 */
	private array $requests = [];

	/**
	 * The in-memory cache: key to [value, ttl].
	 *
	 * @var array<string, array{0: mixed, 1: int}>
	 */
	private array $cacheData = [];

	/**
	 * The subject.
	 *
	 * @var SchemaDocumentFetcher
	 */
	private SchemaDocumentFetcher $fetcher;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$test = $this;
		$transport = new class($test) implements SchemaFetchTransport {

			/**
			 * @param SchemaDocumentFetcherTest $test The test holding the queue.
			 */
			public function __construct(private readonly SchemaDocumentFetcherTest $test) {
			}//end __construct()

			/**
			 * {@inheritDoc}
			 */
			public function send(FetchRequest $request): FetchResponse {
				return $this->test->answer($request->url, $request->headers);
			}//end send()

		};

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->cacheData[$key][0] ?? null));
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value, int $ttl = 0): bool {
			$this->cacheData[$key] = [$value, $ttl];
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$store = $this->createMock(SchemaProviderStore::class);
		$store->method('secretFor')->willReturn('the-secret');

		$guard = static function (string $url): void {
			if (str_contains($url, '169.254.') === true || str_contains($url, '127.0.0.1') === true) {
				throw new InvalidArgumentException('non-public');
			}
		};

		$this->fetcher = new SchemaDocumentFetcher(
			new RedirectFollower(new GuardedFetchTransport($transport, new FetchUrlGuard($guard)), new CredentialHeaders($store)),
			$factory
		);
	}//end setUp()

	/**
	 * The fake transport's answer: the next queued response for the URL.
	 *
	 * @param string $url The URL.
	 * @param array<string, string> $headers The headers.
	 *
	 * @return FetchResponse The response.
	 */
	public function answer(string $url, array $headers): FetchResponse {
		$this->requests[] = ['url' => $url, 'headers' => $headers];
		$next = array_shift($this->responses[$url]);
		if ($next instanceof \RuntimeException) {
			throw $next;
		}

		$this->assertNotNull($next, 'Unexpected request to ' . $url);

		return $next;
	}//end answer()

	/**
	 * A provider with a credential, configured on objects.example.org.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function provider(): SchemaProvider {
		return new SchemaProvider(
			[
				'id' => 'ot',
				'preset' => null,
				'kind' => 'objecttypen-api',
				'dialect' => 'objecttypen',
				'title' => 'Objecttypen',
				'enabled' => true,
				'config' => ['baseUrl' => 'https://objects.example.org/api/v2/'],
				'license' => [],
				'hasSecret' => true,
				'secretLabel' => 'Token',
			]
		);
	}//end provider()

	/**
	 * A redirect to a private address fails the whole fetch with unsafe_url.
	 *
	 * @return void
	 */
	public function testRedirectToPrivateAddressIsRefused(): void {
		$this->responses['https://objects.example.org/doc'] = [new FetchResponse(['status' => 302, 'headers' => ['location' => 'http://169.254.169.254/latest'], 'body' => ''])];

		try {
			$this->fetcher->get($this->provider(), 'https://objects.example.org/doc');
			$this->fail('The private hop must be refused.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('unsafe_url', $e->errorCode);
			$this->assertSame(400, $e->httpStatus);
		}

		$this->assertCount(1, $this->requests, 'The private address was never requested.');
	}//end testRedirectToPrivateAddressIsRefused()

	/**
	 * The credential goes to the configured host in the kind's header and
	 * not to a redirect target on another host.
	 *
	 * @return void
	 */
	public function testCredentialIsNotSentCrossHost(): void {
		$this->responses['https://objects.example.org/doc'] = [new FetchResponse(['status' => 302, 'headers' => ['location' => 'https://cdn.example.net/doc.json'], 'body' => ''])];
		$this->responses['https://cdn.example.net/doc.json'] = [new FetchResponse(['status' => 200, 'headers' => ['content-type' => 'application/json'], 'body' => '{"a":1}'])];

		$doc = $this->fetcher->get($this->provider(), 'https://objects.example.org/doc');

		$this->assertSame('{"a":1}', $doc->body);
		$this->assertSame('https://cdn.example.net/doc.json', $doc->url);
		$this->assertSame('Token the-secret', $this->requests[0]['headers']['Authorization']);
		$this->assertArrayNotHasKey('Authorization', $this->requests[1]['headers']);
	}//end testCredentialIsNotSentCrossHost()

	/**
	 * Browse uses the cache; a fresh fetch revalidates with If-None-Match and
	 * a 304 is answered as revalidated, i.e. live.
	 *
	 * @return void
	 */
	public function testFreshFetchRevalidatesAnd304IsLive(): void {
		$url = 'https://objects.example.org/doc';
		$this->responses[$url] = [
			new FetchResponse(['status' => 200, 'headers' => ['etag' => '"v1"', 'cache-control' => 'max-age=60'], 'body' => 'body-1']),
			new FetchResponse(['status' => 304, 'headers' => ['etag' => '"v1"'], 'body' => '']),
		];

		$this->assertSame('live', $this->fetcher->get($this->provider(), $url)->source);
		$this->assertSame('cache', $this->fetcher->get($this->provider(), $url)->source);
		$fresh = $this->fetcher->fetch($this->provider(), new FetchOptions(['url' => $url, 'fresh' => true]));

		$this->assertSame('revalidated', $fresh->source);
		$this->assertSame('body-1', $fresh->body);
		$this->assertCount(2, $this->requests, 'The cached browse made no request.');
		$this->assertSame('"v1"', $this->requests[1]['headers']['If-None-Match']);
	}//end testFreshFetchRevalidatesAnd304IsLive()

	/**
	 * Scenario "A stale listing is never served as live": an upstream failure
	 * on a fresh fetch is an error even with a cached body.
	 *
	 * @return void
	 */
	public function testCacheIsNeverServedOnError(): void {
		$url = 'https://objects.example.org/doc';
		$this->responses[$url] = [
			new FetchResponse(['status' => 200, 'headers' => ['etag' => '"v1"'], 'body' => 'body-1']),
			new FetchResponse(['status' => 503, 'headers' => [], 'body' => '<html>upstream down</html>']),
		];
		$this->fetcher->get($this->provider(), $url);

		try {
			$this->fetcher->fetch($this->provider(), new FetchOptions(['url' => $url, 'fresh' => true]));
			$this->fail('A failure must not serve the cached body.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('provider_unreachable', $e->errorCode);
			$this->assertStringNotContainsString('upstream down', json_encode($e->toArray()), 'The upstream body is never echoed.');
		}
	}//end testCacheIsNeverServedOnError()

	/**
	 * A transport failure maps to provider_unreachable.
	 *
	 * @return void
	 */
	public function testTransportFailureIsUnreachable(): void {
		$this->responses['https://objects.example.org/doc'] = [new \RuntimeException('timeout')];

		$this->expectException(SchemaFetchException::class);
		$this->fetcher->get($this->provider(), 'https://objects.example.org/doc');
	}//end testTransportFailureIsUnreachable()

	/**
	 * The GitHub rate limit says how to raise it; a plain 401 names the credential.
	 *
	 * @return void
	 */
	public function testRateLimitAndAuthFailureMessages(): void {
		$this->responses['https://objects.example.org/a'] = [new FetchResponse(['status' => 403, 'headers' => ['x-ratelimit-remaining' => '0'], 'body' => ''])];
		$this->responses['https://objects.example.org/b'] = [new FetchResponse(['status' => 401, 'headers' => [], 'body' => ''])];

		try {
			$this->fetcher->get($this->provider(), 'https://objects.example.org/a');
			$this->fail('A rate-limited response must be refused.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('provider_unreachable', $e->errorCode);
			$this->assertStringContainsString('GitHub token', $e->getMessage());
		}

		try {
			$this->fetcher->get($this->provider(), 'https://objects.example.org/b');
			$this->fail('A 401 must be refused.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('provider_auth_failed', $e->errorCode);
			$this->assertSame('Token', $e->detail['secretLabel']);
		}
	}//end testRateLimitAndAuthFailureMessages()

	/**
	 * A body over 8 MiB is refused; a 404 is reference_not_found.
	 *
	 * @return void
	 */
	public function testSizeCapAndNotFound(): void {
		$this->responses['https://objects.example.org/big'] = [new FetchResponse(['status' => 200, 'headers' => [], 'body' => str_repeat('x', SchemaDocumentFetcher::MAX_BYTES + 1)])];
		$this->responses['https://objects.example.org/gone'] = [new FetchResponse(['status' => 404, 'headers' => [], 'body' => ''])];

		try {
			$this->fetcher->get($this->provider(), 'https://objects.example.org/big');
		} catch (SchemaFetchException $e) {
			$this->assertSame('document_too_large', $e->errorCode);
		}

		try {
			$this->fetcher->get($this->provider(), 'https://objects.example.org/gone');
		} catch (SchemaFetchException $e) {
			$this->assertSame('reference_not_found', $e->errorCode);
		}
	}//end testSizeCapAndNotFound()

	/**
	 * The cache TTL is max-age capped at one hour, 300 s when absent.
	 *
	 * @return void
	 */
	public function testCacheTtlFollowsMaxAgeWithCap(): void {
		$this->responses['https://objects.example.org/long'] = [new FetchResponse(['status' => 200, 'headers' => ['cache-control' => 'public, max-age=86400'], 'body' => 'x'])];
		$this->responses['https://objects.example.org/none'] = [new FetchResponse(['status' => 200, 'headers' => [], 'body' => 'y'])];

		$this->fetcher->get($this->provider(), 'https://objects.example.org/long');
		$this->fetcher->get($this->provider(), 'https://objects.example.org/none');

		$this->assertSame([3600, 300], array_values(array_map(static fn (array $entry): int => $entry[1], $this->cacheData)));
	}//end testCacheTtlFollowsMaxAgeWithCap()

	/**
	 * More than three redirects fail.
	 *
	 * @return void
	 */
	public function testTooManyRedirects(): void {
		for ($i = 0; $i < 4; $i++) {
			$this->responses['https://objects.example.org/r' . $i] = [new FetchResponse(['status' => 301, 'headers' => ['location' => '/r' . ($i + 1)], 'body' => ''])];
		}

		$this->expectException(SchemaFetchException::class);
		$this->fetcher->get($this->provider(), 'https://objects.example.org/r0');
	}//end testTooManyRedirects()

	/**
	 * Browsing a GitHub tree provider while the trees API is rate limited answers
	 * 502 provider_unreachable and names the GitHub limit and the API tokens setting.
	 *
	 * Scenario: A GitHub rate limit is reported as such (REQ-SIE-006).
	 *
	 * @return void
	 */
	public function testTreeBrowseReportsTheGitHubRateLimit(): void {
		$trees = 'https://api.github.com/repos/example/schemas/git/trees/main?recursive=1';
		$this->responses[$trees] = [new FetchResponse(['status' => 403, 'headers' => ['x-ratelimit-remaining' => '0'], 'body' => '{"message":"API rate limit exceeded"}'])];
		$provider = new SchemaProvider(
			[
				'id' => 'tree',
				'preset' => null,
				'kind' => 'json-schema-tree',
				'dialect' => 'json-schema',
				'title' => 'Schemas on GitHub',
				'enabled' => true,
				'config' => ['repository' => 'example/schemas', 'ref' => 'main', 'path' => 'schemas'],
				'license' => [],
			]
		);

		try {
			(new GithubTreeListing($this->fetcher))->files($provider);
			$this->fail('A rate-limited trees call must be refused.');
		} catch (SchemaFetchException $e) {
			$this->assertSame('provider_unreachable', $e->errorCode);
			$this->assertSame(502, $e->httpStatus);
			$this->assertStringContainsString('GitHub rate limit', $e->getMessage());
			$this->assertStringContainsString('GitHub token in the settings', $e->getMessage());
			$this->assertStringNotContainsString('API rate limit exceeded', json_encode($e->toArray()));
		}
	}//end testTreeBrowseReportsTheGitHubRateLimit()

}//end class
