<?php

/**
 * Unit tests for OAuth2MetadataWriter.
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
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use OCA\OpenRegister\Service\Credential\OAuth2MetadataWriter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins how the metadata writer merges onto the stored credential and when it only logs.
 */
final class OAuth2MetadataWriterTest extends TestCase {

	/**
	 * A stored credential object.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setObject(['provider' => 'github', 'status' => 'relink_needed', 'lastError' => 'old']);

		return $entity;
	}//end entity()

	/**
	 * A writer over the given object operations.
	 *
	 * @param ObjectOperationsInterface $objects The object operations.
	 * @param LoggerInterface|null      $logger  The logger.
	 *
	 * @return OAuth2MetadataWriter The writer.
	 */
	private function writer(ObjectOperationsInterface $objects, ?LoggerInterface $logger=null): OAuth2MetadataWriter {
		return new OAuth2MetadataWriter(
			objects: new OAuth2CredentialObjects(objectService: $objects),
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end writer()

	/**
	 * The metadata is merged over the stored data, without the @self block.
	 *
	 * @return void
	 */
	public function testWriteMergesOverTheStoredDataWithoutSelf(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$saved = null;
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): ?ObjectEntity {
				$saved = $object;
				return null;
			}
		);

		$this->writer($objects)->write(credentialId: 'uuid-1', metadata: ['status' => 'active', 'lastError' => '']);

		$this->assertSame('github', $saved['provider']);
		$this->assertSame('active', $saved['status']);
		$this->assertSame('', $saved['lastError']);
		$this->assertArrayNotHasKey('@self', $saved);
	}//end testWriteMergesOverTheStoredDataWithoutSelf()

	/**
	 * A credential that is not stored is logged, not thrown, and nothing is saved.
	 *
	 * @return void
	 */
	public function testMissingCredentialIsLoggedNotThrown(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('uuid-9'));

		$this->writer($objects, $logger)->write(credentialId: 'uuid-9', metadata: ['status' => 'active']);
	}//end testMissingCredentialIsLoggedNotThrown()

	/**
	 * A failed save is logged with its reason, not thrown.
	 *
	 * @return void
	 */
	public function testFailedSaveIsLoggedNotThrown(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->entity());
		$objects->method('saveObject')->willThrowException(new RuntimeException('database down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('database down'));

		$this->writer($objects, $logger)->write(credentialId: 'uuid-1', metadata: ['status' => 'active']);
	}//end testFailedSaveIsLoggedNotThrown()

	/**
	 * The uuid of a stored credential is its object's uuid; an unstored one is refused.
	 *
	 * @return void
	 */
	public function testUuidOfAnswersTheStoredUuidOrRefuses(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnOnConsecutiveCalls($this->entity(), null);
		$writer = $this->writer($objects);

		$this->assertSame('uuid-1', $writer->uuidOf(credentialId: 'uuid-1'));

		$this->expectException(RuntimeException::class);
		$writer->uuidOf(credentialId: 'uuid-9');
	}//end testUuidOfAnswersTheStoredUuidOrRefuses()
}//end class
