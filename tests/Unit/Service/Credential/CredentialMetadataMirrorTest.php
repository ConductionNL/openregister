<?php

/**
 * CredentialMetadataMirrorTest
 *
 * The credential object side of an OAuth2 refresh: the stored credential is found
 * past RBAC and multitenancy, and non-secret metadata is merged onto it without
 * ever failing the refresh.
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
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Credential\CredentialMetadataMirror;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialMetadataMirror::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
final class CredentialMetadataMirrorTest extends TestCase {

	/**
	 * A stored credential row.
	 *
	 * @param string $uuid The row's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function stored(string $uuid): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setObject(['name' => 'GitHub', 'status' => 'active']);

		return $row;
	}//end stored()

	public function testTheUuidIsTheStoredRowsFoundPastRbacAndMultitenancy(): void {
		$seen = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			function (string|int $id, ObjectFindOptions $options = new ObjectFindOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ObjectEntity {
				$seen = [$id, $options->register, $options->schema, $_rbac, $_multitenancy];
				return $this->stored(uuid: 'cred-uuid');
			}
		);

		$uuid = (new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class)))->uuidOf(credentialId: 'cred-slug');

		$this->assertSame('cred-uuid', $uuid);
		$this->assertSame(['cred-slug', CredentialBrokerStoreInterface::REGISTER, CredentialBrokerStoreInterface::SCHEMA, false, false], $seen);
	}//end testTheUuidIsTheStoredRowsFoundPastRbacAndMultitenancy()

	public function testACredentialThatIsNotStoredIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(RuntimeException::class);
		(new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class)))->uuidOf(credentialId: 'missing');
	}//end testACredentialThatIsNotStoredIsRefused()

	public function testAStoredRowWithoutUuidIsRefused(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(new ObjectEntity());

		$this->expectException(RuntimeException::class);
		(new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class)))->uuidOf(credentialId: 'cred-slug');
	}//end testAStoredRowWithoutUuidIsRefused()

	public function testTheMetadataIsMergedOverTheStoredPropertiesUnderItsUuid(): void {
		$saved = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->stored(uuid: 'cred-uuid'));
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$saved): ObjectEntity {
				$saved = [$object, $options->uuid, $options->target->register, $options->target->schema, $_rbac, $_multitenancy];
				return new ObjectEntity();
			}
		);

		(new CredentialMetadataMirror(objectService: $objects, logger: $this->createMock(LoggerInterface::class)))
			->write(credentialId: 'cred-slug', metadata: ['status' => 'relink_required', 'lastError' => 'invalid_grant']);

		$this->assertSame('GitHub', $saved[0]['name']);
		$this->assertSame('relink_required', $saved[0]['status']);
		$this->assertSame('invalid_grant', $saved[0]['lastError']);
		$this->assertArrayNotHasKey('@self', $saved[0]);
		$this->assertSame(['cred-uuid', CredentialBrokerStoreInterface::REGISTER, CredentialBrokerStoreInterface::SCHEMA, false, false], array_slice($saved, 1));
	}//end testTheMetadataIsMergedOverTheStoredPropertiesUnderItsUuid()

	public function testAFailedWriteIsLoggedAndNotThrown(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->stored(uuid: 'cred-uuid'));
		$objects->method('saveObject')->willThrowException(new RuntimeException('database is down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('database is down'));

		(new CredentialMetadataMirror(objectService: $objects, logger: $logger))->write(credentialId: 'cred-slug', metadata: ['status' => 'active']);
	}//end testAFailedWriteIsLoggedAndNotThrown()

	public function testAMissingCredentialIsLoggedAndNothingIsSaved(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new CredentialMetadataMirror(objectService: $objects, logger: $logger))->write(credentialId: 'missing', metadata: ['status' => 'active']);
	}//end testAMissingCredentialIsLoggedAndNothingIsSaved()
}//end class
