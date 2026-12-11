<?php

/**
 * Tail tests for ClientCredentialsExchange: a successful answer that is not JSON.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\ClientCredentialsExchange;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A 200 whose body is not JSON is an upstream failure that names no secret.
 */
#[CoversClass(ClientCredentialsExchange::class)]
#[UsesClass(CredentialUpstreamException::class)]
final class ClientCredentialsExchangeTailTest extends TestCase {

	/**
	 * An HTML 200 page from the token endpoint is refused as not JSON.
	 *
	 * @return void
	 */
	public function testANonJsonSuccessIsAnUpstreamFailure(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn('<html>login</html>');
		$response->method('getStatusCode')->willReturn(200);
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('isLocalCacheAvailable')->willReturn(false);

		$this->expectException(CredentialUpstreamException::class);
		$this->expectExceptionMessage('token endpoint returned a body that is not JSON');

		(new ClientCredentialsExchange($clients, $caches))->accessToken(
			exchange: ['grantType' => 'client_credentials', 'tokenEndpoint' => 'https://auth.example.nl/oauth2/token'],
			credentialId: 'c1',
			clientId: 'my-client',
			clientSecret: 'S3CRET'
		);
	}//end testANonJsonSuccessIsAnUpstreamFailure()
}//end class
