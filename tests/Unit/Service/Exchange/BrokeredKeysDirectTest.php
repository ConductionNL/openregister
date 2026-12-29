<?php

/**
 * BrokeredKeysDirectTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Exchange\BrokeredKeys}'s
 * provider check, key removal and key decoding, which the export-key suites
 * only reach through the export key service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-export-keys-are-kept-in-the-credential-broker
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Exchange\BrokeredKeys;
use OCA\OpenRegister\Service\Exchange\ExportKeyException;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\OpenRegister\Tests\Unit\Support\BrokerOverCredentialObjects;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Provider check, removal and decoding of a brokered key.
 */
final class BrokeredKeysDirectTest extends TestCase {
	use BrokerOverCredentialObjects;

	/** @var CredentialBrokerService&MockObject */
	private CredentialBrokerService $broker;

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var CredentialStore&MockObject */
	private CredentialStore $store;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private BrokeredKeys $keys;

	/**
	 * Build the keys over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->store   = $this->createMock(CredentialStore::class);
		$this->broker  = $this->brokerOver(objects: $this->objects, store: $this->store);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->keys    = new BrokeredKeys($this->broker, $this->logger);
	}//end setUp()

	/**
	 * A credential of the expected provider passes the check.
	 *
	 * @return void
	 */
	public function testAssertProviderPassesTheMatchingProvider(): void {
		$this->objects->method('find')->willReturn($this->credential(provider: BrokeredKeys::EXPORT_PROVIDER));

		$this->keys->assertProvider(keyId: 'k-1', provider: BrokeredKeys::EXPORT_PROVIDER);

		$this->addToAssertionCount(1);
	}//end testAssertProviderPassesTheMatchingProvider()

	/**
	 * Another provider's credential, a missing one and a failing lookup are all refused alike.
	 *
	 * @return void
	 */
	public function testAssertProviderRefusesEverythingElse(): void {
		$answers = [
			'another provider' => $this->credential(provider: BrokeredKeys::JOB_PROVIDER),
			'no provider' => new ObjectEntity(),
			'not found' => null,
			'lookup fails' => new RuntimeException('database down'),
		];

		foreach ($answers as $case => $answer) {
			$objects = $this->createMock(ObjectOperationsInterface::class);
			if ($answer instanceof RuntimeException) {
				$objects->method('find')->willThrowException($answer);
			} else {
				$objects->method('find')->willReturn($answer);
			}

			$keys = new BrokeredKeys($this->brokerOver(objects: $objects, store: $this->store), $this->logger);
			try {
				$keys->assertProvider(keyId: 'k-1', provider: BrokeredKeys::EXPORT_PROVIDER);
				$this->fail($case . ' must be refused.');
			} catch (ExportKeyException $exception) {
				$this->assertSame((new ExportKeyException())->getMessage(), $exception->getMessage(), $case);
			}
		}
	}//end testAssertProviderRefusesEverythingElse()

	/**
	 * Get checks the provider before it asks the broker for the secret.
	 *
	 * @return void
	 */
	public function testGetRefusesAnotherProvidersKeyWithoutResolving(): void {
		$this->objects->method('find')->willReturn($this->credential(provider: BrokeredKeys::JOB_PROVIDER));
		$this->broker->expects($this->never())->method('resolveInjectable');

		$this->expectException(ExportKeyException::class);
		$this->keys->get(keyId: 'k-1', provider: BrokeredKeys::EXPORT_PROVIDER, organisation: 'org-1');
	}//end testGetRefusesAnotherProvidersKeyWithoutResolving()

	/**
	 * Get resolves the secret for the acting organisation and decodes it.
	 *
	 * @return void
	 */
	public function testGetDecodesTheResolvedSecret(): void {
		$key = random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
		$this->objects->method('find')->willReturn($this->credential(provider: BrokeredKeys::EXPORT_PROVIDER));
		$this->broker->expects($this->once())->method('resolveInjectable')
			->with('k-1', BrokeredKeys::APP_ID, null, 'org-1')
			->willReturn(BrokeredKeys::encode(key: $key));

		$this->assertSame($key, $this->keys->get(keyId: 'k-1', provider: BrokeredKeys::EXPORT_PROVIDER, organisation: 'org-1'));
	}//end testGetDecodesTheResolvedSecret()

	/**
	 * Remove deletes the credential object and the stored secret.
	 *
	 * @return void
	 */
	public function testRemoveDeletesBoth(): void {
		$this->objects->expects($this->once())->method('deleteObject');
		$this->store->expects($this->once())->method('delete')->with('k-1', 'organisation');
		$this->logger->expects($this->never())->method('error');

		$this->assertTrue($this->keys->remove(keyId: 'k-1'));
	}//end testRemoveDeletesBoth()

	/**
	 * A failing credential delete still deletes the stored secret, logs and answers false.
	 *
	 * @return void
	 */
	public function testRemoveGoesOnAfterTheCredentialDeleteFails(): void {
		$this->objects->method('deleteObject')->willThrowException(new RuntimeException('gone'));
		$this->store->expects($this->once())->method('delete');
		$this->logger->expects($this->once())->method('error')
			->with('[BrokeredKeys] could not delete the key', ['credential' => 'k-1']);

		$this->assertFalse($this->keys->remove(keyId: 'k-1'));
	}//end testRemoveGoesOnAfterTheCredentialDeleteFails()

	/**
	 * A failing secret delete logs and answers false.
	 *
	 * @return void
	 */
	public function testRemoveReportsAFailingSecretDelete(): void {
		$this->store->method('delete')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('error')
			->with('[BrokeredKeys] could not delete the key', ['credential' => 'k-1']);

		$this->assertFalse($this->keys->remove(keyId: 'k-1'));
	}//end testRemoveReportsAFailingSecretDelete()

	/**
	 * Decode refuses an empty secret, a non-base64 one and a key of the wrong length.
	 *
	 * @return void
	 */
	public function testDecodeRefusesWhatIsNoKey(): void {
		$secrets = [
			'null' => null,
			'empty' => '',
			'not base64' => '!!!',
			'short key' => BrokeredKeys::encode(key: 'short'),
		];

		foreach ($secrets as $case => $secret) {
			try {
				BrokeredKeys::decode(secret: $secret);
				$this->fail($case . ' must be refused.');
			} catch (ExportKeyException) {
				$this->addToAssertionCount(1);
			}
		}
	}//end testDecodeRefusesWhatIsNoKey()

	/**
	 * Decode gives back the exact 32-byte key an encoded secret holds, and refuses a key one byte too long.
	 *
	 * @return void
	 */
	public function testDecodeReturnsTheEncodedKey(): void {
		$key = str_repeat("\x01\xfe", SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES / 2);

		$this->assertSame($key, BrokeredKeys::decode(secret: BrokeredKeys::encode(key: $key)));

		$this->expectException(ExportKeyException::class);
		BrokeredKeys::decode(secret: BrokeredKeys::encode(key: $key . 'x'));
	}//end testDecodeReturnsTheEncodedKey()

	/**
	 * A stored credential of a provider.
	 *
	 * @param string $provider The provider.
	 *
	 * @return ObjectEntity The credential.
	 */
	private function credential(string $provider): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject(['provider' => $provider]);
		return $entity;
	}//end credential()
}//end class
