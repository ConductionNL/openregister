<?php

/**
 * CredentialBrokerPortTest
 *
 * The credential broker answers the Integrations port other areas reach it through:
 * the register and schema slugs keep their literals, providerOf() reads the provider
 * and forget() removes both the credential object and its stored secret.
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
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Tests\Unit\Support\BrokerOverCredentialObjects;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The broker behind CredentialBrokerInterface.
 */
final class CredentialBrokerPortTest extends TestCase {
	use BrokerOverCredentialObjects;

	/**
	 * The slugs keep the literals the stored credentials were written under.
	 *
	 * @return void
	 */
	public function testTheSlugsKeepTheirLiterals(): void {
		$this->assertSame('credential-broker', CredentialBrokerInterface::REGISTER);
		$this->assertSame('brokeredcredential', CredentialBrokerInterface::SCHEMA);
		$this->assertSame(CredentialBrokerInterface::REGISTER, CredentialBrokerService::REGISTER);
		$this->assertSame(CredentialBrokerInterface::SCHEMA, CredentialBrokerService::SCHEMA);
	}//end testTheSlugsKeepTheirLiterals()

	/**
	 * Integrations binds the port to the broker.
	 *
	 * @return void
	 */
	public function testIntegrationsBindsThePortToTheBroker(): void {
		$this->assertSame(CredentialBrokerService::class, IntegrationWiring::bindings()[CredentialBrokerInterface::class]);
		$this->assertTrue(is_subclass_of(CredentialBrokerService::class, CredentialBrokerInterface::class));
	}//end testIntegrationsBindsThePortToTheBroker()

	/**
	 * The provider of a credential, and null for a missing, provider-less or unreadable one.
	 *
	 * @return void
	 */
	public function testProviderOfReadsTheProvider(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('k-1');
		$entity->setObject(['provider' => 'openregister-export-key']);

		$answers = [
			'found' => [$entity, 'openregister-export-key'],
			'no provider' => [new ObjectEntity(), null],
			'not found' => [null, null],
			'lookup fails' => [new RuntimeException('database down'), null],
		];
		foreach ($answers as $case => [$answer, $expected]) {
			$objects = $this->createMock(ObjectOperationsInterface::class);
			if ($answer instanceof RuntimeException) {
				$objects->method('find')->willThrowException($answer);
			} else {
				$objects->method('find')->willReturn($answer);
			}

			$broker = $this->brokerOver(objects: $objects, store: $this->createMock(CredentialStore::class));
			$this->assertSame($expected, $broker->providerOf(credentialId: 'k-1'), $case);
		}
	}//end testProviderOfReadsTheProvider()

	/**
	 * Forget deletes the object and the secret under the given scope.
	 *
	 * @return void
	 */
	public function testForgetDeletesBoth(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('deleteObject');
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('delete')->with('k-1', 'organisation');

		$this->brokerOver(objects: $objects, store: $store)->forget(credentialId: 'k-1', scope: 'organisation');
	}//end testForgetDeletesBoth()

	/**
	 * A failing object delete still deletes the secret, then forget throws.
	 *
	 * @return void
	 */
	public function testForgetGoesOnAfterAFailureAndThenThrows(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('deleteObject')->willThrowException(new RuntimeException('gone'));
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('delete');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not remove the credential object of credential k-1');
		$this->brokerOver(objects: $objects, store: $store)->forget(credentialId: 'k-1', scope: 'personal');
	}//end testForgetGoesOnAfterAFailureAndThenThrows()
}//end class
