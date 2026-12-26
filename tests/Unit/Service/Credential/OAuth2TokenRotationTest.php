<?php

/**
 * Unit tests for OAuth2TokenRotation.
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
 * @spec openspec/specs/credential-oauth2-token-set/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialLock;
use OCA\OpenRegister\Service\Credential\CredentialRelinkNotifier;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialMirror;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use OCA\OpenRegister\Service\Credential\OAuth2MetadataWriter;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshExchange;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshStores;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
use OCA\OpenRegister\Service\Credential\OAuth2RotationTools;
use OCA\OpenRegister\Service\Credential\OAuth2TokenCustody;
use OCA\OpenRegister\Service\Credential\OAuth2TokenRotation;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the lock handling of a rotation and the relink of a set without a refresh token.
 */
final class OAuth2TokenRotationTest extends TestCase {

	/** @var CredentialLock&MockObject */
	private CredentialLock $lock;

	/** @var OAuth2RefreshExchange&MockObject */
	private OAuth2RefreshExchange $exchange;

	/** @var array<int, array<string, mixed>> What was saved on the credential object. */
	private array $saved = [];

	/**
	 * Build the rotation over a mocked lock and exchange and a real custody.
	 *
	 * @return OAuth2TokenRotation The rotation.
	 */
	private function rotation(): OAuth2TokenRotation {
		$this->lock     = $this->createMock(CredentialLock::class);
		$this->exchange = $this->createMock(OAuth2RefreshExchange::class);

		$entity = new ObjectEntity();
		$entity->setUuid('cred-1');
		$entity->setObject(['provider' => 'mastodon', 'status' => 'active']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($entity);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): ?ObjectEntity {
				$this->saved[] = $object;
				return null;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new OAuth2TokenRotation(
			custody: new OAuth2TokenCustody(
				stores: new OAuth2RefreshStores(credentialStore: $this->createMock(CredentialStore::class), objectService: $objects),
				mirror: new OAuth2CredentialMirror(
					writer: new OAuth2MetadataWriter(objects: new OAuth2CredentialObjects(objectService: $objects), logger: $logger),
					notifier: $this->createMock(CredentialRelinkNotifier::class)
				)
			),
			tools: new OAuth2RotationTools(lock: $this->lock, exchange: $this->exchange)
		);
	}//end rotation()

	/**
	 * The refresh target of the test credential.
	 *
	 * @return OAuth2RefreshTarget The target.
	 */
	private static function target(): OAuth2RefreshTarget {
		return new OAuth2RefreshTarget(
			credential: ['provider' => 'mastodon', 'owner' => 'alice'],
			provider: ['identifier' => 'mastodon'],
			address: new TokenSetAddress(credentialId: 'cred-1', scope: 'personal'),
			actingUserId: null
		);
	}//end target()

	/**
	 * The lock is released when the token exchange throws.
	 *
	 * @return void
	 */
	public function testRotateLockedReleasesTheLockWhenTheExchangeThrows(): void {
		$rotation = $this->rotation();
		$this->exchange->method('redeemFor')->willThrowException(new RuntimeException('upstream down'));
		$this->lock->expects($this->once())->method('release')->with('cred-1');

		$this->expectException(RuntimeException::class);
		$rotation->rotateLocked(target: self::target(), current: OAuth2TokenSet::fromResponse(response: ['access_token' => 'at', 'refresh_token' => 'rt']));
	}//end testRotateLockedReleasesTheLockWhenTheExchangeThrows()

	/**
	 * A refused lock throws an upstream error and asks nothing of the provider.
	 *
	 * @return void
	 */
	public function testAcquireAndRotateThrowsWhenTheLockIsRefused(): void {
		$rotation = $this->rotation();
		$this->lock->method('acquire')->willReturn(false);
		$this->exchange->expects($this->never())->method('redeemFor');
		$this->lock->expects($this->never())->method('release');

		$this->expectException(CredentialUpstreamException::class);
		$rotation->acquireAndRotate(target: self::target(), current: OAuth2TokenSet::fromResponse(response: ['access_token' => 'at', 'refresh_token' => 'rt']));
	}//end testAcquireAndRotateThrowsWhenTheLockIsRefused()

	/**
	 * A set without a refresh token marks the credential relink-needed and throws, and the lock is released.
	 *
	 * @return void
	 */
	public function testASetWithoutRefreshTokenNeedsARelink(): void {
		$rotation = $this->rotation();
		$this->exchange->expects($this->never())->method('redeemFor');
		$this->lock->expects($this->once())->method('release')->with('cred-1');

		try {
			$rotation->rotateLocked(target: self::target(), current: OAuth2TokenSet::fromResponse(response: ['access_token' => 'at']));
			$this->fail('a set without a refresh token must need a relink');
		} catch (CredentialRelinkRequiredException) {
			$this->assertSame('relink_needed', $this->saved[0]['status']);
			$this->assertSame('no_refresh_token', $this->saved[0]['lastError']);
		}
	}//end testASetWithoutRefreshTokenNeedsARelink()
}//end class
