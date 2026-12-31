<?php

/**
 * ClientCredentialsExchangeTest — the client_credentials round trip and its token cache.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\ClientCredentialsExchange;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\ClientCredentialsExchange::class)]
class ClientCredentialsExchangeTest extends TestCase {
	private const BLOCK = [
		'grantType' => 'client_credentials',
		'tokenEndpoint' => 'https://auth.example.nl/oauth2/token',
		'scope' => 'brp.personen',
	];

	/** @var array<int, array{url: string, options: array<string, mixed>}> Every token request made. */
	private array $posts = [];

	/** @var array<string, mixed> The answer the token endpoint gives. */
	private array $answer = ['access_token' => 'TOKEN-1', 'token_type' => 'Bearer', 'expires_in' => 3600];

	/** @var integer The status the token endpoint answers with. */
	private int $status = 200;

	/** @var array<string, array{0: mixed, 1: int}> The in-memory cache: value and ttl by key. */
	private array $stored = [];

	protected function setUp(): void {
		$this->posts  = [];
		$this->stored = [];
	}

	public function testItPostsTheGrantWithBasicClientAuthByDefault(): void {
		$result = $this->exchange()->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertSame(['token' => 'TOKEN-1', 'cached' => false], $result);
		$this->assertCount(1, $this->posts);
		$this->assertSame('https://auth.example.nl/oauth2/token', $this->posts[0]['url']);
		$this->assertSame(['grant_type' => 'client_credentials', 'scope' => 'brp.personen'], $this->posts[0]['options']['body']);
		$this->assertSame(['my-client', 'S3CRET'], $this->posts[0]['options']['auth']);
	}

	public function testClientSecretPostSendsTheClientInTheForm(): void {
		$block = self::BLOCK + ['clientAuth' => 'client_secret_post'];
		$this->exchange()->accessToken(exchange: $block, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertArrayNotHasKey('auth', $this->posts[0]['options']);
		$this->assertSame('my-client', $this->posts[0]['options']['body']['client_id']);
		$this->assertSame('S3CRET', $this->posts[0]['options']['body']['client_secret']);
	}

	public function testASecondCallUsesTheCachedTokenUntilJustBeforeItExpires(): void {
		$exchange = $this->exchange();
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		$second = $exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertSame(['token' => 'TOKEN-1', 'cached' => true], $second);
		$this->assertCount(1, $this->posts, 'one exchange for a burst of calls');
		$ttls = array_column($this->stored, 1);
		$this->assertSame([3600 - ClientCredentialsExchange::EXPIRY_MARGIN], $ttls);
		$this->assertNotContains('S3CRET', array_keys($this->stored));
	}

	public function testARotatedSecretStartsANewToken(): void {
		$exchange = $this->exchange();
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'OLD');
		$this->answer['access_token'] = 'TOKEN-2';
		$result = $exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'NEW');

		$this->assertSame(['token' => 'TOKEN-2', 'cached' => false], $result);
		$this->assertCount(2, $this->posts);
	}

	public function testAnotherTokenEndpointStartsANewToken(): void {
		$exchange = $this->exchange();
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		$this->answer['access_token'] = 'TOKEN-2';
		$moved  = ['tokenEndpoint' => 'https://auth2.example.nl/oauth2/token'] + self::BLOCK;
		$result = $exchange->accessToken(exchange: $moved, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertSame(['token' => 'TOKEN-2', 'cached' => false], $result);
		$this->assertSame('https://auth2.example.nl/oauth2/token', $this->posts[1]['url']);
		$this->assertCount(2, $this->stored);
	}

	public function testFreshSkipsAndReplacesTheCachedToken(): void {
		$exchange = $this->exchange();
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		$this->answer['access_token'] = 'TOKEN-2';
		$fresh = $exchange->freshAccessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		$after = $exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertSame(['token' => 'TOKEN-2', 'cached' => false], $fresh);
		$this->assertSame(['token' => 'TOKEN-2', 'cached' => true], $after);
	}

	public function testAnAnswerWithoutExpiresInIsNotCached(): void {
		unset($this->answer['expires_in']);
		$exchange = $this->exchange();
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertCount(2, $this->posts);
		$this->assertSame([], $this->stored);
	}

	public function testItWorksWithoutAMemoryCache(): void {
		$exchange = $this->exchange(cache: false);
		$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		$result = $exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');

		$this->assertSame(['token' => 'TOKEN-1', 'cached' => false], $result);
		$this->assertCount(2, $this->posts);
	}

	public function testARefusalNamesTheStatusAndErrorCodeButNeverTheBody(): void {
		$this->status = 401;
		$this->answer = ['error' => 'invalid_client', 'error_description' => 'client S3CRET is unknown'];

		try {
			$this->exchange()->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
			$this->fail('a refused exchange must throw');
		} catch (CredentialUpstreamException $refused) {
			$this->assertSame('token endpoint refused the exchange (HTTP 401, invalid_client)', $refused->getMessage());
			$this->assertStringNotContainsString('S3CRET', $refused->getMessage());
		}

		$this->assertSame([], $this->stored);
	}

	/**
	 * A success status with an error code is still a refusal, a non-success status without one names
	 * only the status, and the error code keeps nothing but lower-case letters and underscores.
	 *
	 * @return void
	 */
	public function testRefusalReasonsForEachStatusAndErrorShape(): void {
		$cases = [
			[200, ['error' => 'invalid_grant'], 'token endpoint refused the exchange (HTTP 200, invalid_grant)'],
			[302, ['token_type' => 'Bearer'], 'token endpoint refused the exchange (HTTP 302)'],
			[400, ['error' => 'Invalid-Scope <b>!</b>'], 'token endpoint refused the exchange (HTTP 400, invalidscopebb)'],
			[503, ['error' => ''], 'token endpoint refused the exchange (HTTP 503)'],
		];

		foreach ($cases as [$status, $answer, $reason]) {
			$this->status = $status;
			$this->answer = $answer;

			try {
				$this->exchange()->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
				$this->fail('HTTP '.$status.' must be refused');
			} catch (CredentialUpstreamException $refused) {
				$this->assertSame($reason, $refused->getMessage());
			}
		}

		$this->assertSame([], $this->stored);
	}

	public function testAnAnswerWithoutAnAccessTokenIsAnUpstreamFailure(): void {
		$this->answer = ['token_type' => 'Bearer'];

		$this->expectException(CredentialUpstreamException::class);
		$this->expectExceptionMessage('token endpoint answered without an access_token');
		$this->exchange()->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
	}

	public function testATransportFailureIsSecretFree(): void {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willThrowException(new RuntimeException('cannot reach https://my-client:S3CRET@auth.example.nl'));
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$exchange = new ClientCredentialsExchange(clientService: $clients, cacheFactory: $this->cacheFactory(available: false));

		try {
			$exchange->accessToken(exchange: self::BLOCK, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
			$this->fail('a transport failure must throw');
		} catch (CredentialUpstreamException $failure) {
			$this->assertSame('token endpoint unreachable: RuntimeException', $failure->getMessage());
		}
	}

	public function testANonHttpsEndpointIsRefusedBeforeAnythingIsSent(): void {
		$block = ['tokenEndpoint' => 'http://auth.example.nl/token'];

		$this->expectException(CredentialAccessDeniedException::class);
		try {
			$this->exchange()->accessToken(exchange: $block, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
		} finally {
			$this->assertSame([], $this->posts);
		}
	}

	public function testAnotherGrantIsRefused(): void {
		$block = self::BLOCK;
		$block['grantType'] = 'password';

		$this->expectException(CredentialAccessDeniedException::class);
		$this->exchange()->accessToken(exchange: $block, credentialId: 'c1', clientId: 'my-client', clientSecret: 'S3CRET');
	}

	/**
	 * The exchange under test, with a recording client and an in-memory cache.
	 *
	 * @param bool $cache Whether the server has a local memory cache.
	 *
	 * @return ClientCredentialsExchange The exchange.
	 */
	private function exchange(bool $cache = true): ClientCredentialsExchange {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options): IResponse {
				$this->posts[] = ['url' => $url, 'options' => $options];
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($this->status);
				$response->method('getBody')->willReturn((string)json_encode($this->answer));
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		return new ClientCredentialsExchange(clientService: $clients, cacheFactory: $this->cacheFactory(available: $cache));
	}

	/**
	 * A cache factory whose local cache is this test's array.
	 *
	 * @param bool $available Whether a local cache is available.
	 *
	 * @return ICacheFactory The factory.
	 */
	private function cacheFactory(bool $available): ICacheFactory {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->stored[$key][0] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl = 0): bool {
				$this->stored[$key] = [$value, $ttl];
				return true;
			}
		);

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn($available);
		$factory->method('createLocal')->willReturn($cache);

		return $factory;
	}
}
