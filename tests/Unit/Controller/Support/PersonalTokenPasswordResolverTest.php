<?php

/**
 * PersonalTokenPasswordResolverTest
 *
 * Resolving an app password the owner pastes to the token it belongs to, and that token's grant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\PersonalTokenGrantCallers;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantIssuing;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantsServices;
use OCA\OpenRegister\Controller\Support\PersonalTokenPasswordResolver;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenActor;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantBinder;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCP\AppFramework\Http;
use OCP\Authentication\Token\IProvider as ITokenProvider;
use OCP\Authentication\Token\IToken;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Controller\Support\PersonalTokenPasswordResolver::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantCallers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantIssuing::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantsServices::class)]
class PersonalTokenPasswordResolverTest extends TestCase
{
    private function resolver(
        mixed $password,
        ?ITokenProvider $tokens,
        ?PersonalTokenGrantStore $store=null
    ): PersonalTokenPasswordResolver {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->with('password')->willReturn($password);

        $services = new PersonalTokenGrantsServices(
            store: $store ?? $this->createMock(PersonalTokenGrantStore::class),
            callers: new PersonalTokenGrantCallers(
                binder: $this->createMock(PersonalTokenGrantBinder::class),
                source: $this->createMock(TokenGrantSource::class),
                tokenProvider: $tokens
            ),
            issuing: new PersonalTokenGrantIssuing(
                validator: $this->createMock(TokenGrantValidator::class),
                catalogue: $this->createMock(PermissionCatalogueInterface::class)
            ),
        );

        return new PersonalTokenPasswordResolver(request: $request, services: $services);
    }

    private function token(int $id, string $uid, string $name): IToken
    {
        $token = $this->createMock(IToken::class);
        $token->method('getId')->willReturn($id);
        $token->method('getUID')->willReturn($uid);
        $token->method('getName')->willReturn($name);
        return $token;
    }

    private function tokensAnswering(string $password, IToken $token): ITokenProvider
    {
        $tokens = $this->createMock(ITokenProvider::class);
        $tokens->expects($this->once())->method('getToken')->with($password)->willReturn($token);
        return $tokens;
    }

    public function testAMissingOrBlankPasswordIsUnprocessable(): void
    {
        foreach ([null, '', '   ', 1234] as $password) {
            $response = $this->resolver($password, $this->createMock(ITokenProvider::class))->respond('alice');

            $this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
            $this->assertSame(['error' => 'an app password is required'], $response->getData());
        }
    }

    public function testTheOwnersTokenIsResolvedWithItsGrant(): void
    {
        $grant = ['verbs' => ['read'], 'schemas' => ['case']];
        $store = $this->createMock(PersonalTokenGrantStore::class);
        $store->expects($this->once())->method('read')->with('alice', '42')
            ->willReturn(['label' => 'Reporting', 'grant' => $grant, 'issuedBy' => 'alice']);

        $response = $this->resolver(
            ' app-pass-1 ',
            $this->tokensAnswering('app-pass-1', $this->token(42, 'alice', 'Laptop')),
            $store
        )->respond('alice');

        $this->assertSame(Http::STATUS_OK, $response->getStatus());
        $data = $response->getData();
        $this->assertSame('42', $data['tokenId']);
        $this->assertSame('Laptop', $data['name']);
        $this->assertSame($grant, $data['grant']['grant']);
        $this->assertSame('Reporting', $data['grant']['label']);
        $this->assertSame(PersonalTokenActor::idOf(tokenId: '42'), $data['grant']['actorVia']);
    }

    public function testATokenWithoutAStoredGrantResolvesWithANullGrant(): void
    {
        $store = $this->createMock(PersonalTokenGrantStore::class);
        $store->method('read')->willReturn(null);

        $response = $this->resolver(
            'app-pass-1',
            $this->tokensAnswering('app-pass-1', $this->token(7, 'alice', 'Phone')),
            $store
        )->respond('alice');

        $this->assertSame(Http::STATUS_OK, $response->getStatus());
        $this->assertSame(['tokenId' => '7', 'name' => 'Phone', 'grant' => null], $response->getData());
    }

    public function testAnotherUsersTokenIsNotFoundAndItsGrantIsNotRead(): void
    {
        $store = $this->createMock(PersonalTokenGrantStore::class);
        $store->expects($this->never())->method('read');

        $response = $this->resolver(
            'bobs-pass',
            $this->tokensAnswering('bobs-pass', $this->token(9, 'bob', 'Bob laptop')),
            $store
        )->respond('alice');

        $this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
        $this->assertSame(['error' => 'This is not one of your app passwords'], $response->getData());
    }

    public function testAnUnknownPasswordIsNotFound(): void
    {
        $tokens = $this->createMock(ITokenProvider::class);
        $tokens->method('getToken')->willThrowException(new RuntimeException('invalid token'));

        $response = $this->resolver('no-such-pass', $tokens)->respond('alice');

        $this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
    }

    public function testWithoutATokenProviderNothingResolves(): void
    {
        $response = $this->resolver('app-pass-1', null)->respond('alice');

        $this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
    }
}
