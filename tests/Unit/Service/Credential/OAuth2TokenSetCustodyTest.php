<?php

/**
 * OAuth2TokenSetCustodyTest: the token set is read from custody and a new one is kept under the stored uuid.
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialMetadataMirror;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSetCustody;
use OCA\OpenRegister\Service\Credential\TokenResponseOptions;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenSetCustody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialMetadataMirror::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\TokenResponseOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\TokenSetAddress::class)]
final class OAuth2TokenSetCustodyTest extends TestCase {

	/**
	 * A stored token set document.
	 *
	 * @return string
	 */
	private function tokenSetJson(): string {
		return OAuth2TokenSet::fromResponse(
			response: ['access_token' => 'ACCESS', 'refresh_token' => 'REFRESH', 'expires_in' => 3600, 'scope' => 'read write'],
			options: new TokenResponseOptions(now: new DateTimeImmutable())
		)->toStoredJson();
	}//end tokenSetJson()

	/**
	 * The custody over a store and an object service.
	 *
	 * @param CredentialStore           $store   The secret store.
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return OAuth2TokenSetCustody
	 */
	private function custody(CredentialStore $store, ObjectOperationsInterface $objects): OAuth2TokenSetCustody {
		$mirror = new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class));

		return new OAuth2TokenSetCustody(credentialStore: $store, mirror: $mirror);
	}//end custody()

	public function testTheStoredSetIsDecoded(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->with('cred-1', 'personal')->willReturn($this->tokenSetJson());

		$set = $this->custody(store: $store, objects: $this->createMock(ObjectOperationsInterface::class))->storedSet(credentialId: 'cred-1', scope: 'personal');

		$this->assertSame('ACCESS', $set->getAccessToken());
		$this->assertSame('REFRESH', $set->getRefreshToken());
	}//end testTheStoredSetIsDecoded()

	public function testNothingStoredIsAccessDenied(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn(null);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('no token set stored for credential');
		$this->custody(store: $store, objects: $this->createMock(ObjectOperationsInterface::class))->storedSet(credentialId: 'cred-1', scope: 'personal');
	}//end testNothingStoredIsAccessDenied()

	public function testAnUnusableDocumentIsAccessDeniedWithoutQuotingIt(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn('{"secret":"LEAKED"');

		try {
			$this->custody(store: $store, objects: $this->createMock(ObjectOperationsInterface::class))->storedSet(credentialId: 'cred-1', scope: 'personal');
			$this->fail('An unusable token set must be refused.');
		} catch (CredentialAccessDeniedException $denied) {
			$this->assertStringStartsWith('stored token set is unusable: ', $denied->getMessage());
			$this->assertStringNotContainsString('LEAKED', $denied->getMessage());
		}
	}//end testAnUnusableDocumentIsAccessDeniedWithoutQuotingIt()

	public function testASetIsKeptUnderTheStoredUuidAndItsMetadataMirrored(): void {
		$stored = new ObjectEntity();
		$stored->setUuid('cred-uuid');
		$stored->setObject(['name' => 'Mastodon', 'status' => 'relink_needed', 'lastError' => 'invalid_grant']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($stored);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object) use (&$saved): ObjectEntity {
				$saved = $object;
				return new ObjectEntity();
			}
		);
		$kept = [];
		$store = $this->createMock(CredentialStore::class);
		$store->method('put')->willReturnCallback(
			function (string $uuid, string $secret, string $scope) use (&$kept): void {
				$kept[] = [$uuid, $scope, OAuth2TokenSet::fromStoredJson(stored: $secret)->getAccessToken()];
			}
		);

		$set = OAuth2TokenSet::fromStoredJson(stored: $this->tokenSetJson());
		$this->custody(store: $store, objects: $objects)->persist(address: new TokenSetAddress(credentialId: 'cred-slug', scope: 'shared'), set: $set);

		$this->assertSame([['cred-uuid', 'shared', 'ACCESS']], $kept);
		$this->assertSame('active', $saved['status']);
		$this->assertSame('', $saved['lastError']);
		$this->assertSame($set->getScopes(), $saved['scopes']);
		$this->assertNotEmpty($saved['lastRefreshedAt']);
		$this->assertArrayNotHasKey('access_token', $saved);
	}//end testASetIsKeptUnderTheStoredUuidAndItsMetadataMirrored()
}//end class
