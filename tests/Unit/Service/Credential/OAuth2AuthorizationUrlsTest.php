<?php

/**
 * OAuth2AuthorizationUrlsTest
 *
 * The authorization URL a user is sent to when connecting an OAuth2 provider: endpoint,
 * client, redirect, state, scopes, PKCE and the provider's extra parameters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\OAuth2AuthorizationRequest;
use OCA\OpenRegister\Service\Credential\OAuth2AuthorizationUrls;
use OCA\OpenRegister\Service\Credential\OAuth2ClientResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2AuthorizationUrls::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2AuthorizationRequest::class)]
class OAuth2AuthorizationUrlsTest extends TestCase
{
    /** @var OAuth2ClientResolver&MockObject */
    private OAuth2ClientResolver $clients;

    /** @var OAuth2AuthorizationUrls The builder under test. */
    private OAuth2AuthorizationUrls $urls;

    /** @var OAuth2AuthorizationRequest The redirect, state and challenge of one connect. */
    private OAuth2AuthorizationRequest $request;

    protected function setUp(): void
    {
        $this->clients = $this->createMock(OAuth2ClientResolver::class);
        $this->clients->method('resolve')->willReturn(['clientId' => 'client-123']);
        $this->urls    = new OAuth2AuthorizationUrls($this->clients);
        $this->request = new OAuth2AuthorizationRequest(
            redirectUri: 'https://nc.example.org/apps/openregister/oauth2/callback',
            state: 'state-abc',
            challenge: 'challenge-xyz',
        );
    }

    private function queryOf(string $url): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        return $query;
    }

    public function testTheUrlCarriesClientRedirectStateAndDefaultScopes(): void
    {
        $provider = [
            'oauth2' => [
                'authorizationEndpoint' => 'https://login.example.com/authorize',
                'defaultScopes'         => ['openid', 'profile'],
            ],
        ];

        $url = $this->urls->build($provider, [], $this->request);

        $this->assertStringStartsWith('https://login.example.com/authorize?', $url);
        $this->assertSame(
            [
                'response_type' => 'code',
                'client_id'     => 'client-123',
                'redirect_uri'  => 'https://nc.example.org/apps/openregister/oauth2/callback',
                'state'         => 'state-abc',
                'scope'         => 'openid profile',
            ],
            $this->queryOf($url)
        );
    }

    public function testTheClientIsResolvedFromTheFlowClaims(): void
    {
        $clients = $this->createMock(OAuth2ClientResolver::class);
        $clients->expects($this->once())
            ->method('resolve')
            ->with(['clientId' => 'cid', 'clientCredentialRef' => 'ref-1'], 'github', 'alice')
            ->willReturn(['clientId' => 'cid']);

        (new OAuth2AuthorizationUrls($clients))->build(
            ['oauth2' => ['authorizationEndpoint' => 'https://github.com/login/oauth/authorize']],
            ['cl' => 'cid', 'cr' => 'ref-1', 'p' => 'github', 'u' => 'alice'],
            $this->request
        );
    }

    public function testClaimedScopesWinAndUseTheProvidersSeparator(): void
    {
        $provider = [
            'oauth2' => [
                'authorizationEndpoint' => 'https://login.example.com/authorize',
                'defaultScopes'         => ['openid'],
                'scopeSeparator'        => ',',
            ],
        ];

        $query = $this->queryOf($this->urls->build($provider, ['sc' => ['repo', 'read:org']], $this->request));

        $this->assertSame('repo,read:org', $query['scope']);
    }

    public function testPkceAddsTheS256Challenge(): void
    {
        $provider = ['oauth2' => ['authorizationEndpoint' => 'https://login.example.com/authorize', 'pkce' => 'S256']];

        $query = $this->queryOf($this->urls->build($provider, [], $this->request));

        $this->assertSame('challenge-xyz', $query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
    }

    public function testWithoutPkceNoChallengeIsSent(): void
    {
        $provider = ['oauth2' => ['authorizationEndpoint' => 'https://login.example.com/authorize']];

        $query = $this->queryOf($this->urls->build($provider, [], $this->request));

        $this->assertArrayNotHasKey('code_challenge', $query);
        $this->assertArrayNotHasKey('code_challenge_method', $query);
    }

    public function testTheProvidersExtraParametersAreAdded(): void
    {
        $provider = [
            'oauth2' => [
                'authorizationEndpoint'   => 'https://accounts.example.com/o/oauth2/auth',
                'authorizationParameters' => ['access_type' => 'offline', 'prompt' => 'consent'],
            ],
        ];

        $query = $this->queryOf($this->urls->build($provider, [], $this->request));

        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('consent', $query['prompt']);
    }

    public function testARelativeEndpointIsJoinedToThePinnedInstance(): void
    {
        $provider = [
            'oauth2' => [
                'authorizationEndpoint'       => '/oauth/authorize',
                'endpointsRelativeToInstance' => true,
            ],
        ];

        $url = $this->urls->build($provider, ['h' => 'https://Gitlab.Example.com'], $this->request);

        $this->assertStringStartsWith('https://gitlab.example.com/oauth/authorize?', $url);
    }

    public function testAProviderWithoutAnAuthorizationEndpointIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('authorizationEndpoint');

        $this->urls->build(['oauth2' => []], [], $this->request);
    }
}
