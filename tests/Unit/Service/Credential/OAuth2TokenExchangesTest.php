<?php

/**
 * Unit tests for OAuth2TokenExchanges.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\ClientCredentialsExchange;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshService;
use OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The broker's token sources hold the two OAuth2 exchanges in one bundle, each absent by default.
 *
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
class OAuth2TokenExchangesTest extends TestCase {

	/**
	 * Token sources built without arguments have no source at all, so every such path denies.
	 *
	 * @return void
	 */
	public function testEmptySourcesHaveNoExchange(): void {
		$sources = new CredentialTokenSources();

		$this->assertNull($sources->oauth2->oauth2Refresh);
		$this->assertNull($sources->oauth2->clientCredentials);
		$this->assertNull($sources->outsideCustody);
		$this->assertNull($sources->githubAppTokens);
		$this->assertNull($sources->secretWriter);
	}//end testEmptySourcesHaveNoExchange()

	/**
	 * The exchanges given are reachable under their own names.
	 *
	 * @return void
	 */
	public function testTheExchangesAreReachableUnderTheirNames(): void {
		$refresh  = $this->createMock(OAuth2RefreshService::class);
		$exchange = $this->createMock(ClientCredentialsExchange::class);

		$sources = new CredentialTokenSources(oauth2: new OAuth2TokenExchanges(oauth2Refresh: $refresh, clientCredentials: $exchange));

		$this->assertSame($refresh, $sources->oauth2->oauth2Refresh);
		$this->assertSame($exchange, $sources->oauth2->clientCredentials);
	}//end testTheExchangesAreReachableUnderTheirNames()
}//end class
