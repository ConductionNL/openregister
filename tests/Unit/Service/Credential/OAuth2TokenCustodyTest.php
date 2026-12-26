<?php

/**
 * OAuth2TokenCustodyTest: the custody write comes first and a failed mirror never fails the call.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialRelinkNotifier;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialMirror;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use OCA\OpenRegister\Service\Credential\OAuth2MetadataWriter;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshStores;
use OCA\OpenRegister\Service\Credential\OAuth2TokenCustody;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Notification\IManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the persist order of a rotated token set.
 */
final class OAuth2TokenCustodyTest extends TestCase {

	/** @var array<int, string> */
	private array $calls = [];

	private function custody(CredentialStore $store, ObjectOperationsInterface $objects, LoggerInterface $logger): OAuth2TokenCustody {
		$mirror = new OAuth2CredentialMirror(
			writer: new OAuth2MetadataWriter(objects: new OAuth2CredentialObjects(objectService: $objects), logger: $logger),
			notifier: new CredentialRelinkNotifier(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				notifications: $this->createMock(IManager::class),
				logger: $logger
			)
		);

		return new OAuth2TokenCustody(stores: new OAuth2RefreshStores(credentialStore: $store, objectService: $objects), mirror: $mirror);
	}//end custody()

	private function entity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setObject(['provider' => 'github']);

		return $entity;
	}//end entity()

	public function testTheSecretIsStoredBeforeTheMetadataIsMirrored(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('put')->willReturnCallback(
			function (string $uuid, string $secret, string $scope): void {
				$this->calls[] = 'put:' . $uuid . ':' . $scope;
			}
		);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (): ?ObjectEntity {
				$this->calls[] = 'save';
				return null;
			}
		);

		$set = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 60]);
		$this->custody($store, $objects, $this->createMock(LoggerInterface::class))
			->persist(address: new TokenSetAddress(credentialId: 'c1', scope: 'organisation'), set: $set);

		$this->assertSame(['put:uuid-1:organisation', 'save'], $this->calls);
	}//end testTheSecretIsStoredBeforeTheMetadataIsMirrored()

	public function testAFailedCustodyWriteNeverReachesTheObject(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('put')->willThrowException(new RuntimeException('vault down'));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$objects->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$set = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at']);
		$this->custody($store, $objects, $this->createMock(LoggerInterface::class))
			->persist(address: new TokenSetAddress(credentialId: 'c1', scope: 'personal'), set: $set);
	}//end testAFailedCustodyWriteNeverReachesTheObject()

	public function testAFailedMirrorIsLoggedAndDoesNotFailThePersist(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('put');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$objects->method('saveObject')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not update credential metadata'));

		$set = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at']);
		$this->custody($store, $objects, $logger)
			->persist(address: new TokenSetAddress(credentialId: 'c1', scope: 'personal'), set: $set);
	}//end testAFailedMirrorIsLoggedAndDoesNotFailThePersist()
}//end class
