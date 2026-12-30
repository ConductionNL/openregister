<?php

/**
 * Unit tests for OAuth2TokenSetAccess.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\BrokerCallRun;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshService;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
use OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSetAccess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The token-set access token: read through the refresh service, refused without an oauth2 block or a refresh service.
 */
final class OAuth2TokenSetAccessTest extends TestCase {

	/**
	 * A token-set run for credential cred-1.
	 *
	 * @param array<string, mixed> $provider The provider.
	 *
	 * @return BrokerCallRun
	 */
	private function tokenRun(array $provider): BrokerCallRun {
		$run = new BrokerCallRun();
		$run->credentialId = 'cred-1';
		$run->scope = 'personal';
		$run->data = ['name' => 'GitHub'];
		$run->provider = $provider;
		$run->actingUserId = 'alice';
		return $run;
	}//end tokenRun()

	public function testTheAccessTokenComesFromTheRefreshServiceForThisCredential(): void {
		$refresh = $this->createMock(OAuth2RefreshService::class);
		$refresh->expects(self::once())->method('accessTokenFor')
			->with(self::callback(static fn (OAuth2RefreshTarget $t): bool => $t->credentialId === 'cred-1'
				&& $t->scope === 'personal'
				&& $t->credential === ['name' => 'GitHub']
				&& $t->actingUserId === 'alice'))
			->willReturn('access-token');
		$tokens = new CredentialTokenSources(oauth2: new OAuth2TokenExchanges(oauth2Refresh: $refresh));

		$token = (new OAuth2TokenSetAccess(tokens: $tokens, logger: $this->createMock(LoggerInterface::class)))
			->accessToken(run: $this->tokenRun(provider: ['oauth2' => ['tokenUrl' => 'https://example.org/token']]));

		self::assertSame('access-token', $token);
	}//end testTheAccessTokenComesFromTheRefreshServiceForThisCredential()

	public function testAProviderWithoutAnOauth2BlockIsRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'[CredentialBrokerService] request denied: provider declares the oauth2-token-set kind but carries no oauth2 block',
			['credential' => 'cred-1']
		);
		$tokens = new CredentialTokenSources(oauth2: new OAuth2TokenExchanges(oauth2Refresh: $this->createMock(OAuth2RefreshService::class)));

		$this->expectException(CredentialAccessDeniedException::class);
		(new OAuth2TokenSetAccess(tokens: $tokens, logger: $logger))->accessToken(run: $this->tokenRun(provider: []));
	}//end testAProviderWithoutAnOauth2BlockIsRefused()

	public function testWithoutARefreshServiceTheCallFailsClosed(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		(new OAuth2TokenSetAccess(tokens: new CredentialTokenSources(), logger: $this->createMock(LoggerInterface::class)))
			->accessToken(run: $this->tokenRun(provider: ['oauth2' => []]));
	}//end testWithoutARefreshServiceTheCallFailsClosed()
}//end class
