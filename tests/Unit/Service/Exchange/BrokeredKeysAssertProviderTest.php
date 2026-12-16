<?php

/**
 * Direct tests for BrokeredKeys::assertProvider(): an export key must be a stored credential of the given provider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Exchange\BrokeredKeys;
use OCA\OpenRegister\Service\Exchange\ExportKeyException;
use OCA\OpenRegister\Tests\Unit\Support\BrokerOverCredentialObjects;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Exchange\BrokeredKeys
 * @uses \OCA\OpenRegister\Service\CauseFrame
 * @uses \OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects
 * @uses \OCA\OpenRegister\Service\Exchange\ExportKeyException
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Contract\ObjectFindOptions
 * @uses \OCA\OpenRegister\Service\Credential\CredentialBrokerService
 * @uses \OCA\OpenRegister\Service\Credential\CredentialOutbound
 * @uses \OCA\OpenRegister\Service\Credential\CredentialPrincipals
 * @uses \OCA\OpenRegister\Service\Credential\CredentialSources
 * @uses \OCA\OpenRegister\Contract\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Contract\BulkSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectSelection
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\Contract\SearchOptions
 */
final class BrokeredKeysAssertProviderTest extends TestCase {
	use BrokerOverCredentialObjects;

	/**
	 * A key stored under the same provider passes.
	 *
	 * @return void
	 */
	public function testSameProviderPasses(): void {
		$this->keys($this->found(['provider' => 'export-age']))->assertProvider('key-1', 'export-age');

		$this->addToAssertionCount(1);
	}

	/**
	 * A key of another provider, or with no provider, is refused.
	 *
	 * @return void
	 */
	public function testOtherOrMissingProviderIsRefused(): void {
		foreach ([['provider' => 'github'], []] as $data) {
			try {
				$this->keys($this->found($data))->assertProvider('key-1', 'export-age');
				$this->fail('expected a refusal');
			} catch (ExportKeyException $refused) {
				$this->addToAssertionCount(1);
			}
		}
	}

	/**
	 * A key that does not exist, or whose lookup fails, is refused the same way.
	 *
	 * @return void
	 */
	public function testMissingOrUnreadableKeyIsRefused(): void {
		$missing = $this->createMock(ObjectOperationsInterface::class);
		$missing->method('find')->willReturn(null);
		$failing = $this->createMock(ObjectOperationsInterface::class);
		$failing->method('find')->willThrowException(new RuntimeException('db weg'));

		foreach ([$missing, $failing] as $objects) {
			try {
				$this->keys($objects)->assertProvider('key-1', 'export-age');
				$this->fail('expected a refusal');
			} catch (ExportKeyException $refused) {
				$this->addToAssertionCount(1);
			}
		}
	}

	/**
	 * An object service that finds `key-1` holding the given data.
	 *
	 * @param array<string, mixed> $data The credential data.
	 *
	 * @return ObjectOperationsInterface
	 */
	private function found(array $data): ObjectOperationsInterface {
		$entity = new ObjectEntity();
		$entity->setUuid('key-1');
		$entity->setObject($data);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->with($this->identicalTo('key-1'))->willReturn($entity);

		return $objects;
	}

	/**
	 * The brokered keys over the given object service.
	 *
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return BrokeredKeys
	 */
	private function keys(ObjectOperationsInterface $objects): BrokeredKeys {
		return new BrokeredKeys(
			$this->brokerOver(objects: $objects, store: $this->createMock(CredentialStore::class)),
			$this->createMock(LoggerInterface::class)
		);
	}
}
