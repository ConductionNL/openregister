<?php

/**
 * OAuth2TokenRotationTest: one rotation spends the refresh token and keeps the
 * result, and a lost grant moves the credential to relink_needed exactly once.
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
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialMetadataMirror;
use OCA\OpenRegister\Service\Credential\CredentialRelinkMarker;
use OCA\OpenRegister\Service\Credential\CredentialRelinkNotifier;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshExchange;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
use OCA\OpenRegister\Service\Credential\OAuth2TokenRotation;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSetCustody;
use OCA\OpenRegister\Service\Credential\TokenResponseOptions;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenRotation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialMetadataMirror::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialRelinkMarker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialUpstreamException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenSetCustody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\TokenResponseOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\TokenSetAddress::class)]
final class OAuth2TokenRotationTest extends TestCase {

	/**
	 * What reached the secret store: [uuid, scope, access token].
	 *
	 * @var array<int, array{0: string, 1: string, 2: string}>
	 */
	private array $kept = [];

	/**
	 * Every metadata object saved onto the credential.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The reasons of every relink announced.
	 *
	 * @var array<int, string>
	 */
	private array $announced = [];

	/**
	 * A rotation over in-memory stores and the given exchange.
	 *
	 * @param OAuth2RefreshExchange&MockObject $exchange The token request.
	 *
	 * @return OAuth2TokenRotation
	 */
	private function rotation(OAuth2RefreshExchange&MockObject $exchange): OAuth2TokenRotation {
		$stored = new ObjectEntity();
		$stored->setUuid('cred-uuid');
		$stored->setObject(['name' => 'Mastodon', 'status' => 'active']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object): ObjectEntity {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);
		$store = $this->createMock(CredentialStore::class);
		$store->method('put')->willReturnCallback(
			function (string $uuid, string $secret, string $scope): void {
				$this->kept[] = [$uuid, $scope, OAuth2TokenSet::fromStoredJson(stored: $secret)->getAccessToken()];
			}
		);
		$notifier = $this->createMock(CredentialRelinkNotifier::class);
		$notifier->method('announce')->willReturnCallback(
			function ($event): void {
				$this->announced[] = $event->getReason();
			}
		);
		$mirror = new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class));

		return new OAuth2TokenRotation(
			custody: new OAuth2TokenSetCustody(credentialStore: $store, mirror: $mirror),
			relink: new CredentialRelinkMarker(mirror: $mirror, notifier: $notifier),
			exchange: $exchange
		);
	}//end rotation()

	/**
	 * A token set, with or without a refresh token.
	 *
	 * @param string|null $refreshToken The refresh token, or null for none.
	 *
	 * @return OAuth2TokenSet
	 */
	private function current(?string $refreshToken): OAuth2TokenSet {
		$response = ['access_token' => 'OLD', 'expires_in' => 60, 'scope' => 'read'];
		if ($refreshToken !== null) {
			$response['refresh_token'] = $refreshToken;
		}

		return OAuth2TokenSet::fromResponse(response: $response, options: new TokenResponseOptions(now: new DateTimeImmutable()));
	}//end current()

	/**
	 * The credential being rotated.
	 *
	 * @return OAuth2RefreshTarget
	 */
	private function target(): OAuth2RefreshTarget {
		return new OAuth2RefreshTarget(
			credential: ['provider' => 'mastodon', 'owner' => 'alice'],
			provider: [],
			address: new TokenSetAddress(credentialId: 'cred-1', scope: 'personal'),
			actingUserId: null
		);
	}//end target()

	public function testTheRotatedSetIsKeptAndReturned(): void {
		$exchange = $this->createMock(OAuth2RefreshExchange::class);
		$exchange->expects($this->once())->method('redeemFor')->with($this->anything(), 'REFRESH')
			->willReturn(['access_token' => 'NEW', 'refresh_token' => 'REFRESH-2', 'expires_in' => 3600]);

		$rotated = $this->rotation(exchange: $exchange)->rotate(target: $this->target(), current: $this->current(refreshToken: 'REFRESH'));

		$this->assertSame('NEW', $rotated->getAccessToken());
		$this->assertSame('REFRESH-2', $rotated->getRefreshToken());
		$this->assertSame([['cred-uuid', 'personal', 'NEW']], $this->kept);
		$this->assertSame('active', $this->saved[0]['status']);
		$this->assertSame([], $this->announced);
	}//end testTheRotatedSetIsKeptAndReturned()

	public function testASetWithoutRefreshTokenIsMarkedForRelinkWithoutCallingTheProvider(): void {
		$exchange = $this->createMock(OAuth2RefreshExchange::class);
		$exchange->expects($this->never())->method('redeemFor');

		try {
			$this->rotation(exchange: $exchange)->rotate(target: $this->target(), current: $this->current(refreshToken: null));
			$this->fail('A set without a refresh token must not rotate.');
		} catch (CredentialRelinkRequiredException $relink) {
			$this->assertStringContainsString('has no refresh token', $relink->getMessage());
		}

		$this->assertSame(['no_refresh_token'], $this->announced);
		$this->assertSame('relink_needed', $this->saved[0]['status']);
		$this->assertSame([], $this->kept);
	}//end testASetWithoutRefreshTokenIsMarkedForRelinkWithoutCallingTheProvider()

	public function testALostGrantIsMarkedOnceAndRethrown(): void {
		$exchange = $this->createMock(OAuth2RefreshExchange::class);
		$exchange->method('redeemFor')->willThrowException(new CredentialRelinkRequiredException(message: 'grant gone'));

		try {
			$this->rotation(exchange: $exchange)->rotate(target: $this->target(), current: $this->current(refreshToken: 'REFRESH'));
			$this->fail('A lost grant must be rethrown.');
		} catch (CredentialRelinkRequiredException $relink) {
			$this->assertSame('grant gone', $relink->getMessage());
		}

		$this->assertSame([OAuth2RefreshExchange::TERMINAL_ERROR], $this->announced);
		$this->assertSame([], $this->kept);
	}//end testALostGrantIsMarkedOnceAndRethrown()

	public function testATransientFailureLeavesTheCredentialAlone(): void {
		$exchange = $this->createMock(OAuth2RefreshExchange::class);
		$exchange->method('redeemFor')->willThrowException(new CredentialUpstreamException(message: 'token endpoint returned 503'));

		try {
			$this->rotation(exchange: $exchange)->rotate(target: $this->target(), current: $this->current(refreshToken: 'REFRESH'));
			$this->fail('A transient failure must be raised.');
		} catch (CredentialUpstreamException $upstream) {
			$this->assertSame('token endpoint returned 503', $upstream->getMessage());
		}

		$this->assertSame([], $this->announced);
		$this->assertSame([], $this->saved);
		$this->assertSame([], $this->kept);
	}//end testATransientFailureLeavesTheCredentialAlone()
}//end class
