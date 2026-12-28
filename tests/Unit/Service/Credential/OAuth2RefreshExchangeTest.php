<?php

/**
 * OAuth2RefreshExchangeTest — spending a refresh token at the provider's token endpoint.
 *
 * Pins the two request shapes (refresh_token and Meta's fb_exchange_token), how the
 * client secret travels (form body or HTTP Basic, never both), where a relative token
 * endpoint is resolved against the credential's pinned host, and the classification
 * the class exists for: `invalid_grant` in a body or inside a raised 400 means relink,
 * every other failure is transient, and no message quotes the provider's answer.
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
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Service\Credential\OAuth2ClientResolver;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshExchange;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * A transport failure that carries a response, as the NC client raises for an HTTP 400.
 */
class OAuth2RefreshExchangeTestHttpFailure extends RuntimeException {
	/**
	 * Constructor.
	 *
	 * @param IResponse|null $response The response the failure carries.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?IResponse $response,
	) {
		parent::__construct('client error: 400');
	}//end __construct()

	/**
	 * The response the failure carries.
	 *
	 * @return IResponse|null
	 */
	public function getResponse(): ?IResponse {
		return $this->response;
	}//end getResponse()
}//end class

/**
 * Unit tests for OAuth2RefreshExchange.
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
 */
class OAuth2RefreshExchangeTest extends TestCase {

	/**
	 * The URL and options the fake client last received, or null when nothing was posted.
	 *
	 * @var array{0: string, 1: array}|null
	 */
	private ?array $sent = null;

	/**
	 * The arguments the client resolver last received.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $resolved = null;

	/**
	 * Build an exchange whose client answers with BODY, or throws FAILURE.
	 *
	 * @param string|null $body The response body.
	 * @param Throwable|null $failure The failure to raise instead of answering.
	 * @param string|null $secret The resolved client secret, or null for a public client.
	 *
	 * @return OAuth2RefreshExchange
	 */
	private function exchange(?string $body, ?Throwable $failure = null, ?string $secret = 's3cret'): OAuth2RefreshExchange {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options) use ($body, $failure): IResponse {
				$this->sent = [$url, $options];
				if ($failure !== null) {
					throw $failure;
				}

				return $this->response(body: (string)$body);
			}
		);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);

		$clients = $this->createMock(OAuth2ClientResolver::class);
		$clients->method('resolve')->willReturnCallback(
			function (array $credential, string $provider, ?string $actingUserId = null) use ($secret): array {
				$this->resolved = ['credential' => $credential, 'provider' => $provider, 'actingUserId' => $actingUserId];
				return ['clientId' => 'cid', 'clientSecret' => $secret];
			}
		);

		return new OAuth2RefreshExchange(clients: $clients, clientService: $service);
	}//end exchange()

	/**
	 * A response mock with BODY.
	 *
	 * @param string $body The body.
	 *
	 * @return IResponse
	 */
	private function response(string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn($body);
		return $response;
	}//end response()

	/**
	 * A refresh target for the given oauth2 block and credential fields.
	 *
	 * @param array $oauth2 The provider's oauth2 block (tokenEndpoint defaults to an absolute URL).
	 * @param array $credential Extra credential fields.
	 *
	 * @return OAuth2RefreshTarget
	 */
	private function target(array $oauth2 = [], array $credential = []): OAuth2RefreshTarget {
		return new OAuth2RefreshTarget(
			credential: $credential + ['provider' => 'acme'],
			provider: ['oauth2' => $oauth2 + ['tokenEndpoint' => 'https://auth.example/token']],
			address: new TokenSetAddress(credentialId: 'cred-1', scope: 'personal'),
			actingUserId: 'alice'
		);
	}//end target()

	/**
	 * The default grant posts refresh_token with the secret in the form and returns the decoded body.
	 *
	 * @return void
	 */
	public function testRefreshTokenGrantWithSecretInForm(): void {
		$result = $this->exchange(body: '{"access_token":"new-at","refresh_token":"new-rt"}')
			->redeemFor(target: $this->target(), refreshToken: 'old-rt');

		self::assertSame(['access_token' => 'new-at', 'refresh_token' => 'new-rt'], $result);
		[$url, $options] = $this->sent;
		self::assertSame('https://auth.example/token', $url);
		self::assertSame(
			['grant_type' => 'refresh_token', 'refresh_token' => 'old-rt', 'client_id' => 'cid', 'client_secret' => 's3cret'],
			$options['body']
		);
		self::assertArrayNotHasKey('auth', $options);
		self::assertSame(['Accept' => 'application/json'], $options['headers']);
		self::assertSame(20, $options['timeout']);
	}//end testRefreshTokenGrantWithSecretInForm()

	/**
	 * The client is resolved for the credential's provider and the target's acting user.
	 *
	 * @return void
	 */
	public function testClientResolvedForProviderAndActingUser(): void {
		$this->exchange(body: '{"access_token":"at"}')->redeemFor(target: $this->target(credential: ['owner' => 'bob']), refreshToken: 'rt');

		self::assertSame('acme', $this->resolved['provider']);
		self::assertSame('alice', $this->resolved['actingUserId']);
		self::assertSame('bob', $this->resolved['credential']['owner']);
	}//end testClientResolvedForProviderAndActingUser()

	/**
	 * Meta's fb_exchange_token grant sends the current token under its own field name.
	 *
	 * @return void
	 */
	public function testFbExchangeTokenGrant(): void {
		$this->exchange(body: '{"access_token":"at"}')
			->redeemFor(target: $this->target(oauth2: ['refreshGrant' => 'fb_exchange_token']), refreshToken: 'short-lived');

		[, $options] = $this->sent;
		self::assertSame(
			['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => 'short-lived', 'client_id' => 'cid', 'client_secret' => 's3cret'],
			$options['body']
		);
		self::assertArrayNotHasKey('refresh_token', $options['body']);
	}//end testFbExchangeTokenGrant()

	/**
	 * client_secret_basic moves the secret into HTTP Basic and out of the form.
	 *
	 * @return void
	 */
	public function testBasicAuthKeepsSecretOutOfForm(): void {
		$this->exchange(body: '{"access_token":"at"}')
			->redeemFor(target: $this->target(oauth2: ['clientAuth' => 'client_secret_basic']), refreshToken: 'rt');

		[, $options] = $this->sent;
		self::assertSame(['cid', 's3cret'], $options['auth']);
		self::assertArrayNotHasKey('client_secret', $options['body']);
		self::assertSame('cid', $options['body']['client_id']);
	}//end testBasicAuthKeepsSecretOutOfForm()

	/**
	 * A public client sends neither a secret nor Basic auth.
	 *
	 * @return void
	 */
	public function testPublicClientSendsNoSecret(): void {
		$this->exchange(body: '{"access_token":"at"}', secret: null)
			->redeemFor(target: $this->target(oauth2: ['clientAuth' => 'client_secret_basic']), refreshToken: 'rt');

		[, $options] = $this->sent;
		self::assertArrayNotHasKey('auth', $options);
		self::assertArrayNotHasKey('client_secret', $options['body']);
	}//end testPublicClientSendsNoSecret()

	/**
	 * A relative token endpoint is resolved against the credential's pinned instance host.
	 *
	 * @return void
	 */
	public function testRelativeEndpointUsesPinnedHost(): void {
		$target = $this->target(
			oauth2: ['tokenEndpoint' => '/oauth/token', 'endpointsRelativeToInstance' => true],
			credential: ['instanceBaseUrl' => 'https://Mastodon.Example/']
		);
		$this->exchange(body: '{"access_token":"at"}')->redeemFor(target: $target, refreshToken: 'rt');

		self::assertSame('https://mastodon.example/oauth/token', $this->sent[0]);
	}//end testRelativeEndpointUsesPinnedHost()

	/**
	 * A relative endpoint with no usable pinned host is refused before anything is posted.
	 *
	 * @return void
	 */
	public function testRelativeEndpointWithoutHostIsRefused(): void {
		$target = $this->target(
			oauth2: ['tokenEndpoint' => '/oauth/token', 'endpointsRelativeToInstance' => true],
			credential: ['instanceBaseUrl' => 'http://10.0.0.1']
		);

		$failure = $this->caught(fn () => $this->exchange(body: '{"access_token":"at"}')->redeemFor(target: $target, refreshToken: 'rt'));

		self::assertSame(CredentialAccessDeniedException::class, $failure::class);
		self::assertStringContainsString('cred-1 has no usable instance host', $failure->getMessage());
		self::assertInstanceOf(\InvalidArgumentException::class, $failure->getPrevious());
		self::assertNull($this->sent);
	}//end testRelativeEndpointWithoutHostIsRefused()

	/**
	 * A provider without a token endpoint is refused as access denied, not relink, before posting.
	 *
	 * @return void
	 */
	public function testMissingTokenEndpointIsRefused(): void {
		$failure = $this->caught(fn () => $this->exchange(body: '{"access_token":"at"}')
			->redeemFor(target: $this->target(oauth2: ['tokenEndpoint' => '  ']), refreshToken: 'rt'));

		self::assertSame(CredentialAccessDeniedException::class, $failure::class);
		self::assertSame('no token endpoint in the catalogue for credential cred-1', $failure->getMessage());
		self::assertNull($this->sent);
	}//end testMissingTokenEndpointIsRefused()

	/**
	 * A provider entry whose oauth2 block is not an array has no token endpoint.
	 *
	 * @return void
	 */
	public function testNonArrayOauth2BlockHasNoEndpoint(): void {
		$target = new OAuth2RefreshTarget(
			credential: ['provider' => 'acme'],
			provider: ['oauth2' => 'https://auth.example/token'],
			address: new TokenSetAddress(credentialId: 'cred-1', scope: 'personal'),
			actingUserId: null
		);

		$failure = $this->caught(fn () => $this->exchange(body: '{"access_token":"at"}')->redeemFor(target: $target, refreshToken: 'rt'));

		self::assertSame(CredentialAccessDeniedException::class, $failure::class);
		self::assertNull($this->sent);
	}//end testNonArrayOauth2BlockHasNoEndpoint()

	/**
	 * An invalid_grant body means the grant is gone: relink, without quoting the body.
	 *
	 * @return void
	 */
	public function testInvalidGrantBodyMeansRelink(): void {
		$failure = $this->caught(fn () => $this->exchange(body: '{"error":"invalid_grant","error_description":"SECRET-DETAIL"}')
			->redeemFor(target: $this->target(), refreshToken: 'rt'));

		self::assertSame(CredentialRelinkRequiredException::class, $failure::class);
		self::assertSame('refresh refused: invalid_grant', $failure->getMessage());
	}//end testInvalidGrantBodyMeansRelink()

	/**
	 * Any other error body is transient: upstream, naming only the code.
	 *
	 * @return void
	 */
	public function testOtherErrorBodyIsUpstream(): void {
		$failure = $this->caught(fn () => $this->exchange(body: '{"error":"temporarily_unavailable","error_description":"SECRET-DETAIL"}')
			->redeemFor(target: $this->target(), refreshToken: 'rt'));

		self::assertSame(CredentialUpstreamException::class, $failure::class);
		self::assertSame('token endpoint returned error temporarily_unavailable', $failure->getMessage());
	}//end testOtherErrorBodyIsUpstream()

	/**
	 * A body that is not JSON is transient, without quoting the body.
	 *
	 * @return void
	 */
	public function testNonJsonBodyIsUpstream(): void {
		$failure = $this->caught(fn () => $this->exchange(body: '<html>SECRET-DETAIL</html>')
			->redeemFor(target: $this->target(), refreshToken: 'rt'));

		self::assertSame(CredentialUpstreamException::class, $failure::class);
		self::assertSame('token endpoint returned a body that is not JSON', $failure->getMessage());
	}//end testNonJsonBodyIsUpstream()

	/**
	 * A body that is valid JSON but not an object is refused like a body that is not JSON.
	 *
	 * accepted() takes the decoded body untyped, so a scalar reaches its is_array guard and must stop there.
	 *
	 * @return void
	 */
	public function testScalarJsonBodyIsUpstream(): void {
		$failure = $this->caught(fn () => $this->exchange(body: '"a-bare-string"')
			->redeemFor(target: $this->target(), refreshToken: 'rt'));

		self::assertSame(CredentialUpstreamException::class, $failure::class);
		self::assertSame('token endpoint returned a body that is not JSON', $failure->getMessage());
	}//end testScalarJsonBodyIsUpstream()

	/**
	 * An invalid_grant inside a raised 400 is relink too, keeping the transport failure as cause.
	 *
	 * @return void
	 */
	public function testInvalidGrantInRaisedFailureMeansRelink(): void {
		$raised = new OAuth2RefreshExchangeTestHttpFailure(
			response: $this->response(body: '{"error":"invalid_grant","error_description":"SECRET-DETAIL"}')
		);

		$failure = $this->caught(fn () => $this->exchange(body: null, failure: $raised)->redeemFor(target: $this->target(), refreshToken: 'rt'));

		self::assertSame(CredentialRelinkRequiredException::class, $failure::class);
		self::assertSame('refresh refused: invalid_grant', $failure->getMessage());
		self::assertSame($raised, $failure->getPrevious());
	}//end testInvalidGrantInRaisedFailureMeansRelink()

	/**
	 * Another error inside a raised failure is transient and names only the failure class.
	 *
	 * @return void
	 */
	public function testOtherErrorInRaisedFailureIsUpstream(): void {
		$raised = new OAuth2RefreshExchangeTestHttpFailure(
			response: $this->response(body: '{"error":"server_error","error_description":"SECRET-DETAIL"}')
		);

		$failure = $this->caught(fn () => $this->exchange(body: null, failure: $raised)->redeemFor(target: $this->target(), refreshToken: 'rt'));

		self::assertSame(CredentialUpstreamException::class, $failure::class);
		self::assertSame('token endpoint unreachable or failing: ' . OAuth2RefreshExchangeTestHttpFailure::class, $failure->getMessage());
		self::assertSame($raised, $failure->getPrevious());
	}//end testOtherErrorInRaisedFailureIsUpstream()

	/**
	 * A raised failure without a response, or with a non-JSON one, is transient.
	 *
	 * @return void
	 */
	public function testRaisedFailureWithoutUsableResponseIsUpstream(): void {
		foreach ([
			new RuntimeException('connection refused'),
			new OAuth2RefreshExchangeTestHttpFailure(response: null),
			new OAuth2RefreshExchangeTestHttpFailure(response: $this->response(body: 'Bad Request'))
		] as $raised) {
			$failure = $this->caught(fn () => $this->exchange(body: null, failure: $raised)->redeemFor(target: $this->target(), refreshToken: 'rt'));

			self::assertSame(CredentialUpstreamException::class, $failure::class);
			self::assertSame($raised, $failure->getPrevious());
		}
	}//end testRaisedFailureWithoutUsableResponseIsUpstream()

	/**
	 * The refresh token and the client secret never appear in a failure message.
	 *
	 * @return void
	 */
	public function testNoSecretInFailureMessages(): void {
		$bodies = ['{"error":"invalid_grant"}', '{"error":"server_error"}', 'not json'];
		foreach ($bodies as $body) {
			$failure = $this->caught(fn () => $this->exchange(body: $body)->redeemFor(target: $this->target(), refreshToken: 'REFRESH-TOKEN-VALUE'));

			self::assertStringNotContainsString('REFRESH-TOKEN-VALUE', $failure->getMessage());
			self::assertStringNotContainsString('s3cret', $failure->getMessage());
		}
	}//end testNoSecretInFailureMessages()

	/**
	 * Run CALL and return what it threw; fail when it threw nothing.
	 *
	 * @param callable $call The call.
	 *
	 * @return Throwable
	 */
	private function caught(callable $call): Throwable {
		try {
			$call();
		} catch (Throwable $failure) {
			return $failure;
		}

		self::fail('expected the exchange to throw');
	}//end caught()
}//end class
