<?php

/**
 * OAuth2ConnectServiceTailTest — the two pass-through members of the connect seam.
 *
 * The controller talks to one connect seam: the per-instance client registration is
 * delegated to OAuth2InstanceClient, and the authorization request is built from the
 * issued state and PKCE challenge. Both are pinned here.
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

use OCA\OpenRegister\Service\Credential\OAuth2AuthorizationRequest;
use OCA\OpenRegister\Service\Credential\OAuth2ClientRegistration;
use OCA\OpenRegister\Service\Credential\OAuth2ClientResolver;
use OCA\OpenRegister\Service\Credential\OAuth2CodeExchange;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectClients;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectService;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectSteps;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionWriter;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceClient;
use OCA\OpenRegister\Service\Credential\OAuth2UpstreamRevoker;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The pass-through members of OAuth2ConnectService.
 */
#[CoversClass(OAuth2ConnectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2AuthorizationUrls::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2ConnectCompletion::class)]
#[UsesClass(OAuth2ConnectClients::class)]
#[UsesClass(OAuth2ConnectSteps::class)]
#[UsesClass(OAuth2ClientRegistration::class)]
#[UsesClass(OAuth2AuthorizationRequest::class)]
class OAuth2ConnectServiceTailTest extends TestCase {

	/**
	 * Build the service around a given instance-client collaborator.
	 *
	 * @param OAuth2InstanceClient&MockObject $instanceClients The instance-client seam.
	 *
	 * @return OAuth2ConnectService
	 */
	private function service(OAuth2InstanceClient&MockObject $instanceClients): OAuth2ConnectService {
		return new OAuth2ConnectService(
			sources: new OAuth2ConnectClients(
				catalogue: $this->createMock(ProviderCatalogue::class),
				clients: $this->createMock(OAuth2ClientResolver::class),
				instanceClients: $instanceClients,
			),
			steps: new OAuth2ConnectSteps(
				exchange: $this->createMock(OAuth2CodeExchange::class),
				writer: $this->createMock(OAuth2ConnectionWriter::class),
				revoker: $this->createMock(OAuth2UpstreamRevoker::class),
			),
		);
	}//end service()

	/**
	 * ensureInstanceClient hands the registration to the instance-client seam and returns its claims.
	 *
	 * @return void
	 */
	public function testEnsureInstanceClientDelegatesAndReturnsTheClaims(): void {
		$registration = new OAuth2ClientRegistration(
			provider: ['id' => 'mastodon'],
			claims: ['cid' => 'c-1'],
			redirectUri: 'https://nc.example/callback',
		);
		$instance     = $this->createMock(OAuth2InstanceClient::class);
		$instance->expects($this->once())
			->method('ensure')
			->with($this->identicalTo($registration))
			->willReturn(['cid' => 'c-1', 'clientId' => 'registered']);

		$claims = $this->service(instanceClients: $instance)->ensureInstanceClient(registration: $registration);

		self::assertSame(['cid' => 'c-1', 'clientId' => 'registered'], $claims);
	}//end testEnsureInstanceClientDelegatesAndReturnsTheClaims()

	/**
	 * authorizationRequest carries the redirect URI, the issued state and the PKCE challenge.
	 *
	 * @return void
	 */
	public function testAuthorizationRequestCarriesStateAndChallenge(): void {
		$instance = $this->createMock(OAuth2InstanceClient::class);
		$instance->expects($this->never())->method('ensure');

		$request = $this->service(instanceClients: $instance)->authorizationRequest(
			redirectUri: 'https://nc.example/callback',
			issued: ['state' => 'signed-state', 'challenge' => 'pkce-challenge', 'verifier' => 'v'],
		);

		self::assertSame('https://nc.example/callback', $request->redirectUri);
		self::assertSame('signed-state', $request->state);
		self::assertSame('pkce-challenge', $request->challenge);
	}//end testAuthorizationRequestCarriesStateAndChallenge()
}//end class
