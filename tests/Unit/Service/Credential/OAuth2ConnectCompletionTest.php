<?php

/**
 * OAuth2ConnectCompletionTest
 *
 * The last step of connecting an OAuth2 provider: resolve the client, redeem the code,
 * and store the connection with the token set the provider answered.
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

use OCA\OpenRegister\Service\Credential\OAuth2ClientResolver;
use OCA\OpenRegister\Service\Credential\OAuth2CodeExchange;
use OCA\OpenRegister\Service\Credential\OAuth2CodeGrant;
use OCA\OpenRegister\Service\Credential\OAuth2CodeRedemption;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectCompletion;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionWriter;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectSteps;
use OCA\OpenRegister\Service\Credential\OAuth2UpstreamRevoker;
use OCA\OpenRegister\Service\Credential\RedeemedConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2ConnectCompletion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2CodeGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2ConnectSteps::class)]
class OAuth2ConnectCompletionTest extends TestCase
{
    private const PROVIDER = ['id' => 'github', 'oauth2' => ['defaultScopes' => ['repo']]];

    private function grant(): OAuth2CodeGrant
    {
        return new OAuth2CodeGrant(code: 'code-1', verifier: 'verifier-1', redirectUri: 'https://nc.example.org/callback');
    }

    public function testANewConnectionIsRedeemedAndStored(): void
    {
        $clients = $this->createMock(OAuth2ClientResolver::class);
        $clients->expects($this->once())->method('resolve')
            ->with(['provider' => 'github', 'clientId' => 'cid', 'clientCredentialRef' => 'ref-1'], 'github', 'alice')
            ->willReturn(['clientId' => 'cid', 'clientSecret' => 's3cret']);

        $exchange = $this->createMock(OAuth2CodeExchange::class);
        $exchange->expects($this->once())->method('redeem')
            ->with(
                $this->callback(
                    function (OAuth2CodeRedemption $redemption): bool {
                        $this->assertSame(self::PROVIDER, $redemption->provider);
                        $this->assertSame('code-1', $redemption->grant->code);
                        $this->assertSame(['clientId' => 'cid', 'clientSecret' => 's3cret'], $redemption->client);
                        $this->assertNull($redemption->instanceBaseUrl);
                        return true;
                    }
                )
            )
            ->willReturn(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600]);

        $writer = $this->createMock(OAuth2ConnectionWriter::class);
        $writer->method('reauthorisationTarget')->willReturn(null);
        $writer->expects($this->once())->method('store')
            ->with(
                $this->callback(
                    function (RedeemedConnection $connection): bool {
                        $this->assertSame(self::PROVIDER, $connection->provider);
                        $this->assertNull($connection->existing);
                        $this->assertSame('at-1', $connection->tokenSet->getAccessToken());
                        $this->assertSame('rt-1', $connection->tokenSet->getRefreshToken());
                        $this->assertSame(['repo'], $connection->tokenSet->getScopes());
                        return true;
                    }
                )
            )
            ->willReturn('connection-uuid');

        $completion = new OAuth2ConnectCompletion(
            $clients,
            new OAuth2ConnectSteps(exchange: $exchange, writer: $writer, revoker: $this->createMock(OAuth2UpstreamRevoker::class))
        );

        $this->assertSame(
            'connection-uuid',
            $completion->connect(self::PROVIDER, ['p' => 'github', 'cl' => ' cid ', 'cr' => 'ref-1', 'u' => 'alice'], $this->grant())
        );
    }

    public function testAReauthorisationKeepsTheExistingClientUnlessTheFlowNamesOne(): void
    {
        $existing = ['provider' => 'github', 'clientId' => 'old-cid', 'clientCredentialRef' => 'old-ref', 'uuid' => 'conn-1'];

        $clients = $this->createMock(OAuth2ClientResolver::class);
        $clients->expects($this->once())->method('resolve')
            ->with(['provider' => 'github', 'clientId' => 'old-cid', 'clientCredentialRef' => 'old-ref', 'uuid' => 'conn-1'], 'github', 'alice')
            ->willReturn(['clientId' => 'old-cid']);

        $exchange = $this->createMock(OAuth2CodeExchange::class);
        $exchange->method('redeem')->willReturn(['access_token' => 'at-2', 'scope' => 'repo read:org']);

        $writer = $this->createMock(OAuth2ConnectionWriter::class);
        $writer->method('reauthorisationTarget')->willReturn($existing);
        $writer->expects($this->once())->method('store')
            ->with($this->callback(fn (RedeemedConnection $connection): bool => $connection->existing === $existing))
            ->willReturn('conn-1');

        $completion = new OAuth2ConnectCompletion(
            $clients,
            new OAuth2ConnectSteps(exchange: $exchange, writer: $writer, revoker: $this->createMock(OAuth2UpstreamRevoker::class))
        );

        // Blank client claims do not overwrite the stored client.
        $this->assertSame('conn-1', $completion->connect(self::PROVIDER, ['p' => 'github', 'cl' => '  ', 'u' => 'alice'], $this->grant()));
    }
}
