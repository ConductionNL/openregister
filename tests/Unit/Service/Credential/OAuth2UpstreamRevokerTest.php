<?php

/**
 * OAuth2UpstreamRevokerTest — revoking a connection at the provider, best effort.
 *
 * Pins that nothing is sent when the catalogue has no revoke endpoint, what the revoke
 * request carries (the stored access token and the client, the secret only for a
 * confidential client), that a relative endpoint follows the credential's pinned host,
 * and that every failure comes back as the reason 'revoke_failed' instead of a throw,
 * so the local disable always happens.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\OAuth2ClientResolver;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshService;
use OCA\OpenRegister\Service\Credential\OAuth2Revocation;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\OAuth2UpstreamRevoker;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for OAuth2UpstreamRevoker.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-disconnecting-revokes-upstream-where-it-can-and-disables-locally
 */
class OAuth2UpstreamRevokerTest extends TestCase {

	/**
	 * Every URL and options the fake client received.
	 *
	 * @var list<array{0: string, 1: array}>
	 */
	private array $sent = [];

	/**
	 * Every warning the logger received.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * The stored-set lookups the refresh service received.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $lookups = [];

	/**
	 * The arguments the client resolver last received.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $resolved = null;

	/**
	 * Build a revoker.
	 *
	 * @param string|null $secret The resolved client secret, or null for a public client.
	 * @param RuntimeException|null $postFails Raised by the HTTP client when set.
	 * @param RuntimeException|null $storeFails Raised by the stored-set read when set.
	 *
	 * @return OAuth2UpstreamRevoker
	 */
	private function revoker(?string $secret = 's3cret', ?RuntimeException $postFails = null, ?RuntimeException $storeFails = null): OAuth2UpstreamRevoker {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options) use ($postFails): IResponse {
				$this->sent[] = [$url, $options];
				if ($postFails !== null) {
					throw $postFails;
				}

				return $this->createMock(IResponse::class);
			}
		);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);

		$refresh = $this->createMock(OAuth2RefreshService::class);
		$refresh->method('storedSet')->willReturnCallback(
			function (string $credentialId, string $scope) use ($storeFails): OAuth2TokenSet {
				$this->lookups[] = [$credentialId, $scope];
				if ($storeFails !== null) {
					throw $storeFails;
				}

				return OAuth2TokenSet::fromStoredJson(stored: '{"accessToken":"ACCESS-TOKEN","refreshToken":"REFRESH-TOKEN"}');
			}
		);

		$clients = $this->createMock(OAuth2ClientResolver::class);
		$clients->method('resolve')->willReturnCallback(
			function (array $credential, string $provider, ?string $actingUserId = null) use ($secret): array {
				$this->resolved = ['provider' => $provider, 'actingUserId' => $actingUserId];
				return ['clientId' => 'cid', 'clientSecret' => $secret];
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return new OAuth2UpstreamRevoker(refresh: $refresh, clients: $clients, clientService: $service, logger: $logger);
	}//end revoker()

	/**
	 * A revocation for the given oauth2 block and credential fields.
	 *
	 * @param array $oauth2 The provider's oauth2 block.
	 * @param array $credential Extra credential fields.
	 *
	 * @return OAuth2Revocation
	 */
	private function revocation(array $oauth2, array $credential = []): OAuth2Revocation {
		return new OAuth2Revocation(
			provider: ['oauth2' => $oauth2],
			credential: $credential + ['provider' => 'acme', 'owner' => 'alice'],
			address: new TokenSetAddress(credentialId: 'cred-1', scope: 'organisation')
		);
	}//end revocation()

	/**
	 * Without a revoke endpoint nothing is read or sent and the result is success.
	 *
	 * @return void
	 */
	public function testNoRevokeEndpointSendsNothing(): void {
		self::assertSame('', $this->revoker()->revoke(revocation: $this->revocation(oauth2: ['tokenEndpoint' => 'https://auth.example/token'])));

		self::assertSame([], $this->sent);
		self::assertSame([], $this->lookups);
		self::assertSame([], $this->warnings);
	}//end testNoRevokeEndpointSendsNothing()

	/**
	 * A confidential client revokes the stored access token with its id and secret.
	 *
	 * @return void
	 */
	public function testRevokesStoredAccessToken(): void {
		$result = $this->revoker()->revoke(revocation: $this->revocation(oauth2: ['revokeEndpoint' => 'https://auth.example/revoke']));

		self::assertSame('', $result);
		self::assertCount(1, $this->sent);
		[$url, $options] = $this->sent[0];
		self::assertSame('https://auth.example/revoke', $url);
		self::assertSame(['token' => 'ACCESS-TOKEN', 'client_id' => 'cid', 'client_secret' => 's3cret'], $options['body']);
		self::assertSame(20, $options['timeout']);
		self::assertSame([['cred-1', 'organisation']], $this->lookups);
		self::assertSame(['provider' => 'acme', 'actingUserId' => 'alice'], $this->resolved);
		self::assertSame([], $this->warnings);
	}//end testRevokesStoredAccessToken()

	/**
	 * A public client sends no secret.
	 *
	 * @return void
	 */
	public function testPublicClientSendsNoSecret(): void {
		$this->revoker(secret: null)->revoke(revocation: $this->revocation(oauth2: ['revokeEndpoint' => 'https://auth.example/revoke']));

		self::assertSame(['token' => 'ACCESS-TOKEN', 'client_id' => 'cid'], $this->sent[0][1]['body']);
	}//end testPublicClientSendsNoSecret()

	/**
	 * A relative revoke endpoint follows the credential's pinned instance host.
	 *
	 * @return void
	 */
	public function testRelativeEndpointUsesPinnedHost(): void {
		$revocation = $this->revocation(
			oauth2: ['revokeEndpoint' => '/oauth/revoke', 'endpointsRelativeToInstance' => true],
			credential: ['instanceBaseUrl' => 'https://Mastodon.Example/']
		);

		self::assertSame('', $this->revoker()->revoke(revocation: $revocation));
		self::assertSame('https://mastodon.example/oauth/revoke', $this->sent[0][0]);
	}//end testRelativeEndpointUsesPinnedHost()

	/**
	 * A relative endpoint without a usable host is reported, not thrown, and nothing is sent.
	 *
	 * @return void
	 */
	public function testRelativeEndpointWithoutHostIsReported(): void {
		$revocation = $this->revocation(oauth2: ['revokeEndpoint' => '/oauth/revoke', 'endpointsRelativeToInstance' => true]);

		self::assertSame('revoke_failed', $this->revoker()->revoke(revocation: $revocation));
		self::assertSame([], $this->sent);
		self::assertCount(1, $this->warnings);
	}//end testRelativeEndpointWithoutHostIsReported()

	/**
	 * A provider that cannot be reached is reported as revoke_failed with a secret-free warning.
	 *
	 * @return void
	 */
	public function testTransportFailureIsReported(): void {
		$result = $this->revoker(postFails: new RuntimeException('connection refused'))
			->revoke(revocation: $this->revocation(oauth2: ['revokeEndpoint' => 'https://auth.example/revoke']));

		self::assertSame('revoke_failed', $result);
		self::assertSame(['[OAuth2ConnectService] upstream revoke failed for cred-1: connection refused'], $this->warnings);
		self::assertStringNotContainsString('ACCESS-TOKEN', $this->warnings[0]);
		self::assertStringNotContainsString('s3cret', $this->warnings[0]);
	}//end testTransportFailureIsReported()

	/**
	 * A token set that cannot be read is reported too, before anything is sent.
	 *
	 * @return void
	 */
	public function testUnreadableTokenSetIsReported(): void {
		$revoker = $this->revoker(storeFails: new CredentialAccessDeniedException(message: 'no token set stored'));

		self::assertSame('revoke_failed', $revoker
			->revoke(revocation: $this->revocation(oauth2: ['revokeEndpoint' => 'https://auth.example/revoke'])));
		self::assertSame([], $this->sent);
		self::assertSame(['[OAuth2ConnectService] upstream revoke failed for cred-1: no token set stored'], $this->warnings);
	}//end testUnreadableTokenSetIsReported()
}//end class
