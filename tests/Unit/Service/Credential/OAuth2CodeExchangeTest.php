<?php

/**
 * OAuth2CodeExchangeTest — redeeming an authorisation code at the provider's token endpoint.
 *
 * Pins how the client secret travels (form body or HTTP Basic, never both), that the
 * PKCE verifier is sent only when the catalogue says S256, and that a transport failure,
 * a non-JSON body or an OAuth error body each refuse instead of returning a token set.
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

use OCA\OpenRegister\Service\Credential\OAuth2CodeExchange;
use OCA\OpenRegister\Service\Credential\OAuth2CodeGrant;
use OCA\OpenRegister\Service\Credential\OAuth2CodeRedemption;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for OAuth2CodeExchange.
 */
class OAuth2CodeExchangeTest extends TestCase {

	/**
	 * The URL and options the fake client last received.
	 *
	 * @var array{0: string, 1: array}|null
	 */
	private ?array $sent = null;

	/**
	 * Build an exchange whose client answers with BODY, or throws when BODY is null.
	 *
	 * @param string|null $body The response body, or null to throw.
	 *
	 * @return OAuth2CodeExchange
	 */
	private function exchange(?string $body): OAuth2CodeExchange {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options) use ($body): IResponse {
				$this->sent = [$url, $options];
				if ($body === null) {
					throw new \RuntimeException('connection refused');
				}

				$response = $this->createMock(IResponse::class);
				$response->method('getBody')->willReturn($body);
				return $response;
			}
		);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);

		return new OAuth2CodeExchange(clientService: $service);
	}//end exchange()

	/**
	 * A redemption for the given oauth2 block and client secret.
	 *
	 * @param array       $oauth2   The provider's oauth2 block.
	 * @param string|null $secret   The client secret, or null for a public client.
	 * @param string|null $instance The instance base URL.
	 *
	 * @return OAuth2CodeRedemption
	 */
	private function redemption(array $oauth2, ?string $secret, ?string $instance=null): OAuth2CodeRedemption {
		return new OAuth2CodeRedemption(
			provider: ['oauth2' => $oauth2 + ['tokenEndpoint' => 'https://auth.example/token']],
			grant: new OAuth2CodeGrant(code: 'the-code', verifier: 'the-verifier', redirectUri: 'https://nc.example/cb'),
			client: ['clientId' => 'cid', 'clientSecret' => $secret],
			instanceBaseUrl: $instance
		);
	}//end redemption()

	/**
	 * A confidential client using post auth sends the secret in the form, with no Basic auth.
	 *
	 * @return void
	 */
	public function testSecretInFormByDefault(): void {
		$result = $this->exchange(body: '{"access_token":"at"}')->redeem(redemption: $this->redemption(oauth2: [], secret: 's3cret'));

		self::assertSame(expected: ['access_token' => 'at'], actual: $result);
		[$url, $options] = $this->sent;
		self::assertSame(expected: 'https://auth.example/token', actual: $url);
		self::assertSame(
			expected: ['grant_type' => 'authorization_code', 'code' => 'the-code', 'redirect_uri' => 'https://nc.example/cb', 'client_id' => 'cid', 'client_secret' => 's3cret'],
			actual: $options['body']
		);
		self::assertArrayNotHasKey('auth', $options);
		self::assertSame(expected: ['Accept' => 'application/json'], actual: $options['headers']);
		self::assertSame(expected: 20, actual: $options['timeout']);
	}//end testSecretInFormByDefault()

	/**
	 * client_secret_basic moves the secret into HTTP Basic and out of the form.
	 *
	 * @return void
	 */
	public function testBasicAuthKeepsSecretOutOfForm(): void {
		$this->exchange(body: '{"access_token":"at"}')->redeem(redemption: $this->redemption(oauth2: ['clientAuth' => 'client_secret_basic'], secret: 's3cret'));

		[, $options] = $this->sent;
		self::assertSame(expected: ['cid', 's3cret'], actual: $options['auth']);
		self::assertArrayNotHasKey('client_secret', $options['body']);
	}//end testBasicAuthKeepsSecretOutOfForm()

	/**
	 * A public client sends neither a secret nor Basic auth, even when the catalogue says basic.
	 *
	 * @return void
	 */
	public function testPublicClientSendsNoSecret(): void {
		$this->exchange(body: '{"access_token":"at"}')->redeem(redemption: $this->redemption(oauth2: ['clientAuth' => 'client_secret_basic'], secret: null));

		[, $options] = $this->sent;
		self::assertArrayNotHasKey('auth', $options);
		self::assertArrayNotHasKey('client_secret', $options['body']);
	}//end testPublicClientSendsNoSecret()

	/**
	 * The PKCE verifier is sent only for S256.
	 *
	 * @return void
	 */
	public function testVerifierOnlyWithPkce(): void {
		$this->exchange(body: '{}')->redeem(redemption: $this->redemption(oauth2: ['pkce' => 'S256'], secret: null));
		self::assertSame(expected: 'the-verifier', actual: $this->sent[1]['body']['code_verifier']);

		$this->exchange(body: '{}')->redeem(redemption: $this->redemption(oauth2: [], secret: null));
		self::assertArrayNotHasKey('code_verifier', $this->sent[1]['body']);
	}//end testVerifierOnlyWithPkce()

	/**
	 * An instance-relative token endpoint is posted to on the instance origin.
	 *
	 * @return void
	 */
	public function testInstanceRelativeEndpoint(): void {
		$redemption = $this->redemption(oauth2: ['tokenEndpoint' => '/oauth/token', 'endpointsRelativeToInstance' => true], secret: null, instance: 'https://mastodon.example');
		$this->exchange(body: '{}')->redeem(redemption: $redemption);

		self::assertSame(expected: 'https://mastodon.example/oauth/token', actual: $this->sent[0]);
	}//end testInstanceRelativeEndpoint()

	/**
	 * A transport failure is wrapped, naming only the failure class.
	 *
	 * @return void
	 */
	public function testTransportFailureWrapped(): void {
		try {
			$this->exchange(body: null)->redeem(redemption: $this->redemption(oauth2: [], secret: 's3cret'));
			self::fail('expected a refusal');
		} catch (RuntimeException $refusal) {
			self::assertSame(expected: 'token exchange failed: RuntimeException', actual: $refusal->getMessage());
			self::assertInstanceOf(RuntimeException::class, $refusal->getPrevious());
		}
	}//end testTransportFailureWrapped()

	/**
	 * A body that is not a JSON object is refused.
	 *
	 * @return void
	 */
	public function testNonJsonBodyRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('token endpoint returned a body that is not JSON');
		$this->exchange(body: '<html>oops</html>')->redeem(redemption: $this->redemption(oauth2: [], secret: null));
	}//end testNonJsonBodyRefused()

	/**
	 * An OAuth error body is refused with the error code.
	 *
	 * @return void
	 */
	public function testErrorBodyRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('token endpoint returned error invalid_grant');
		$this->exchange(body: '{"error":"invalid_grant","access_token":"at"}')->redeem(redemption: $this->redemption(oauth2: [], secret: null));
	}//end testErrorBodyRefused()
}//end class
