<?php

/**
 * OAuth2CredentialMirrorTest: the metadata mirror and metadata writer of a credential object.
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
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-non-secret-connection-metadata-lives-on-the-credential-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialRelinkNotifier;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialMirror;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use OCA\OpenRegister\Service\Credential\OAuth2MetadataWriter;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Notification\IManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins what is written onto the credential object and when the write is skipped.
 */
final class OAuth2CredentialMirrorTest extends TestCase {

	private function entity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setObject(['provider' => 'github', 'status' => 'relink_needed']);

		return $entity;
	}//end entity()

	private function mirror(ObjectOperationsInterface $objects, ?LoggerInterface $logger = null): OAuth2CredentialMirror {
		$logger ??= $this->createMock(LoggerInterface::class);

		return new OAuth2CredentialMirror(
			writer: new OAuth2MetadataWriter(objects: new OAuth2CredentialObjects(objectService: $objects), logger: $logger),
			notifier: new CredentialRelinkNotifier(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				notifications: $this->createMock(IManager::class),
				logger: $logger
			)
		);
	}//end mirror()

	public function testMirroringASetMarksTheCredentialActiveAndClearsTheError(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$saved = null;
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ?ObjectEntity {
				$saved = $object;
				return null;
			}
		);

		$set = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at', 'expires_in' => 60, 'scope' => 'repo']);
		$this->mirror($objects)->mirrorSet(credentialId: 'uuid-1', set: $set);

		$this->assertSame('active', $saved['status']);
		$this->assertSame('', $saved['lastError']);
		$this->assertSame('github', $saved['provider']);
		$this->assertArrayNotHasKey('accessToken', $saved);
		$this->assertNotEmpty($saved['lastRefreshedAt']);
	}//end testMirroringASetMarksTheCredentialActiveAndClearsTheError()

	public function testAMissingCredentialObjectIsLoggedNotThrown(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('uuid-9'));

		$set = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at']);
		$this->mirror($objects, $logger)->mirrorSet(credentialId: 'uuid-9', set: $set);
	}//end testAMissingCredentialObjectIsLoggedNotThrown()

	public function testUuidOfRefusesAnUnstoredCredential(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->mirror($objects)->uuidOf(credentialId: 'nope');
	}//end testUuidOfRefusesAnUnstoredCredential()

	public function testUuidOfReturnsTheStoredUuid(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());

		$this->assertSame('uuid-1', $this->mirror($objects)->uuidOf(credentialId: 'alias'));
	}//end testUuidOfReturnsTheStoredUuid()

	public function testRelinkNeededIsWrittenWithTheProviderReason(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$saved = null;
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ?ObjectEntity {
				$saved = $object;
				return null;
			}
		);

		$target = new OAuth2RefreshTarget(
			credential: ['provider' => 'github', 'owner' => 'alice'],
			provider: [],
			address: new TokenSetAddress(credentialId: 'uuid-1', scope: 'personal'),
			actingUserId: null
		);
		$this->mirror($objects)->markRelinkNeeded(target: $target, reason: 'invalid_grant');

		$this->assertSame('relink_needed', $saved['status']);
		$this->assertSame('invalid_grant', $saved['lastError']);
	}//end testRelinkNeededIsWrittenWithTheProviderReason()
}//end class
