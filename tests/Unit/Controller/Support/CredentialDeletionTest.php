<?php

/**
 * CredentialDeletion: deleting a credential and refusing one still in use.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the credential delete endpoint support (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialDeletion;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Controller\Support\CredentialVaultCatalogue;
use OCA\OpenRegister\Controller\Support\CredentialVaultProviders;
use OCA\OpenRegister\Controller\Support\CredentialVaultStore;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialReferences;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCP\AppFramework\Http;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for CredentialDeletion.
 */
class CredentialDeletionTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The secret store.
	 *
	 * @var CredentialStore&MockObject
	 */
	private CredentialStore&MockObject $store;

	/**
	 * Mock the object service and the secret store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->store   = $this->createMock(CredentialStore::class);
	}

	/**
	 * Real references over an app config where app 'mail' stores $configValue under key 'account'.
	 *
	 * @param string $configValue The stored config value.
	 *
	 * @return CredentialReferences
	 */
	private function references(string $configValue): CredentialReferences {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getApps')->willReturn(['mail']);
		$appConfig->method('getAllValues')->willReturn(['account' => $configValue]);
		return new CredentialReferences(
			appConfig: $appConfig,
			dispatcher: $this->createMock(IEventDispatcher::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * The deletion over this request and platform.
	 *
	 * @param array              $params The request parameters.
	 * @param CredentialPlatform $platform The platform bundle.
	 *
	 * @return CredentialDeletion
	 */
	private function deletion(array $params=[], ?CredentialPlatform $platform=null): CredentialDeletion {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$services = new CredentialControllerServices(
			session: $blank(ControllerSession::class),
			vault: new CredentialVault(
				store: new CredentialVaultStore(
					objectService: $this->objects,
					credentialStore: $this->store
				),
				providers: new CredentialVaultProviders(
					catalogue: new CredentialVaultCatalogue(
						catalogue: $this->createMock(ProviderCatalogueInterface::class),
						broker: $blank(CredentialBrokerService::class)
					)
				)
			),
			tokens: $blank(CredentialTokens::class),
			platform: ($platform ?? new CredentialPlatform())
		);
		return new CredentialDeletion(services: $services, request: $request);
	}

	/**
	 * Deleting removes the credential object and then its secret.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheObjectAndTheSecret(): void {
		$this->objects->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion): bool {
				$this->assertSame('cred-1', $deletion->uuid);
				$this->assertSame(CredentialBrokerService::REGISTER, $deletion->target->register);
				$this->assertSame(CredentialBrokerService::SCHEMA, $deletion->target->schema);
				return true;
			}
		);
		$this->store->expects($this->once())->method('delete')->with('cred-1', 'organisation');
		$response = $this->deletion()->deleteCredential('cred-1', 'organisation');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['message' => 'Deleted'], $response->getData());
	}

	/**
	 * A failing object delete is a 500 and keeps the secret.
	 *
	 * @return void
	 */
	public function testAFailedDeleteKeepsTheSecret(): void {
		$this->objects->method('deleteObject')->willThrowException(new RuntimeException('locked'));
		$this->store->expects($this->never())->method('delete');
		$response = $this->deletion()->deleteCredential('cred-1', 'personal');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Unable to delete credential'], $response->getData());
	}

	/**
	 * A credential still named in app config is a 409 listing where.
	 *
	 * @return void
	 */
	public function testAReferencedCredentialIsAConflict(): void {
		$platform = new CredentialPlatform(references: $this->references('{"credential":"cred-1"}'));
		$response = $this->deletion(platform: $platform)->stillReferenced('cred-1');
		$this->assertNotNull($response);
		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$data = $response->getData();
		$this->assertSame([['app' => 'mail', 'location' => 'config:account', 'label' => '']], $data['references']);
		$this->assertSame(
			'This credential is still in use. Point these settings at another credential first, or delete with force=true.',
			$data['message']
		);
	}

	/**
	 * The conflict message is translated when a translator is wired.
	 *
	 * @return void
	 */
	public function testTheConflictMessageIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturn('vertaald');
		$platform = new CredentialPlatform(l10n: $l10n, references: $this->references('cred-1'));
		$this->assertSame('vertaald', $this->deletion(platform: $platform)->stillReferenced('cred-1')->getData()['message']);
	}

	/**
	 * Unreferenced, forced, or without a finder: no refusal.
	 *
	 * @return void
	 */
	public function testNoRefusalWhenFreeForcedOrUnchecked(): void {
		$this->assertNull($this->deletion(platform: new CredentialPlatform(references: $this->references('other')))->stillReferenced('cred-1'));
		foreach ([true, 'true', '1'] as $force) {
			$platform = new CredentialPlatform(references: $this->references('cred-1'));
			$this->assertNull($this->deletion(['force' => $force], $platform)->stillReferenced('cred-1'));
		}
		$this->assertNull($this->deletion()->stillReferenced('cred-1'));
	}

	/**
	 * Only true, 'true' and '1' force; anything else still refuses.
	 *
	 * @return void
	 */
	public function testOtherForceValuesDoNotForce(): void {
		foreach (['yes', 1, 'TRUE'] as $force) {
			$platform = new CredentialPlatform(references: $this->references('cred-1'));
			$this->assertNotNull($this->deletion(['force' => $force], $platform)->stillReferenced('cred-1'));
		}
	}
}
