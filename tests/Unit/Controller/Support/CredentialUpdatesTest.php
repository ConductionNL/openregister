<?php

/**
 * Unit tests for CredentialUpdates.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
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

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialUpdates;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for CredentialUpdates: validation, secret rotation and the metadata save.
 */
class CredentialUpdatesTest extends TestCase {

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
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The provider catalogue.
	 *
	 * @var ProviderCatalogueInterface&MockObject
	 */
	private ProviderCatalogueInterface&MockObject $catalogue;

	/**
	 * Mock the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectOperationsInterface::class);
		$this->store     = $this->createMock(CredentialStore::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->catalogue = $this->createMock(ProviderCatalogueInterface::class);
		$this->catalogue->method('get')->willReturnCallback(
			static fn (string $provider): ?array => ($provider === 'github' ? ['id' => 'github'] : null)
		);
	}

	/**
	 * The updates over these request parameters.
	 *
	 * @param array                         $params   The request parameters.
	 * @param DeclaredProviderResolver|null $declared The declared-provider resolver.
	 *
	 * @return CredentialUpdates
	 */
	private function updates(array $params, ?DeclaredProviderResolver $declared=null): CredentialUpdates {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => (array_key_exists($key, $params) === true ? $params[$key] : $default)
		);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$services = new CredentialControllerServices(
			session: new ControllerSession(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class),
				logger: $this->logger
			),
			vault: new CredentialVault(
				objectService: $this->objects,
				credentialStore: $this->store,
				catalogue: $this->catalogue,
				broker: $blank(CredentialBrokerService::class),
				declared: $declared
			),
			tokens: $blank(CredentialTokens::class),
			platform: new CredentialPlatform()
		);
		return new CredentialUpdates(services: $services, request: $request);
	}

	/**
	 * A stored credential with this property bag.
	 *
	 * @param array $object The stored properties.
	 *
	 * @return ObjectEntity
	 */
	private function existing(array $object): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setObject($object);
		return $entity;
	}

	/**
	 * A saved credential whose serialised form is $data.
	 *
	 * @param array $data The serialised form.
	 *
	 * @return ObjectEntity
	 */
	private function saved(array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}

	/**
	 * A rename with new allowed apps saves the merged bag under the stored uuid and rotates nothing.
	 *
	 * @return void
	 */
	public function testAnUpdateSavesTheMergedMetadata(): void {
		$this->store->expects($this->never())->method('put');
		$saved = [];
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
				$saved = ['object' => $object, 'options' => $options];
				return $this->saved(['name' => 'Renamed']);
			}
		);
		$response = $this->updates(['name' => ' Renamed ', 'allowedApps' => ['mail', '']])
			->update($this->existing(['name' => 'Old', 'provider' => 'github', 'allowedApps' => []]), 'cred-1');
		$this->assertSame(['id' => 'uuid-1', 'name' => 'Renamed', 'provider' => 'github', 'allowedApps' => ['mail']], $saved['object']);
		$this->assertSame('uuid-1', $saved['options']->uuid);
		$this->assertSame(CredentialBrokerService::REGISTER, $saved['options']->target->register);
		$this->assertSame(CredentialBrokerService::SCHEMA, $saved['options']->target->schema);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['name' => 'Renamed'], $response->getData());
	}

	/**
	 * A new secret is written to the vault under the credential's own scope before the metadata is saved.
	 *
	 * @return void
	 */
	public function testANewSecretIsRotatedInTheCredentialsScope(): void {
		$this->store->expects($this->once())->method('put')->with('uuid-1', 'fresh', 'organisation');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->saved([]));
		$response = $this->updates(['secret' => '  fresh '])
			->update($this->existing(['provider' => 'github', 'scope' => 'organisation']), 'cred-1');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	/**
	 * A credential with no or an unknown stored scope rotates as personal.
	 *
	 * @return void
	 */
	public function testAnUnknownStoredScopeRotatesAsPersonal(): void {
		$this->store->expects($this->once())->method('put')->with('uuid-1', 'fresh', 'personal');
		$this->objects->method('saveObject')->willReturn($this->saved([]));
		$this->updates(['secret' => 'fresh'])->update($this->existing(['provider' => 'github', 'scope' => 'team']), 'cred-1');
	}

	/**
	 * Moving the credential to another host is refused before anything is written.
	 *
	 * @return void
	 */
	public function testRepointingTheHostIsABadRequest(): void {
		$this->store->expects($this->never())->method('put');
		$this->objects->expects($this->never())->method('saveObject');
		$response = $this->updates(['instanceBaseUrl' => 'https://evil.example', 'secret' => 'x'])
			->update($this->existing(['provider' => 'github', 'instanceBaseUrl' => 'https://git.example']), 'cred-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Invalid credential request'], $response->getData());
	}

	/**
	 * Restating the same host is not a repoint.
	 *
	 * @return void
	 */
	public function testRestatingTheSameHostIsAllowed(): void {
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->saved([]));
		$response = $this->updates(['instanceBaseUrl' => ' https://git.example '])
			->update($this->existing(['provider' => 'github', 'instanceBaseUrl' => 'https://git.example']), 'cred-1');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	/**
	 * A name above the length bound is refused.
	 *
	 * @return void
	 */
	public function testANameAboveTheBoundIsABadRequest(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$response = $this->updates(['name' => str_repeat('a', 256)])->update($this->existing(['provider' => 'github']), 'cred-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	/**
	 * Adding another app to an app-declared provider's credential is refused.
	 *
	 * @return void
	 */
	public function testWideningADeclaredProviderIsABadRequest(): void {
		$declared = $this->createMock(DeclaredProviderResolver::class);
		$declared->method('declaringApp')->willReturn('pipelinq');
		$this->objects->expects($this->never())->method('saveObject');
		$response = $this->updates(['allowedApps' => ['pipelinq', 'mail']], $declared)
			->update($this->existing(['provider' => 'pipelinq:crm', 'allowedApps' => ['pipelinq']]), 'cred-1');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	/**
	 * A vault failure on rotation is a logged 500 and the metadata is not saved.
	 *
	 * @return void
	 */
	public function testARotationFailureStopsTheUpdate(): void {
		$this->store->method('put')->willThrowException(new RuntimeException('vault down'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('could not rotate'), ['credentialId' => 'cred-1']);
		$this->objects->expects($this->never())->method('saveObject');
		$response = $this->updates(['secret' => 'fresh'])->update($this->existing(['provider' => 'github']), 'cred-1');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Unable to update credential'], $response->getData());
	}

	/**
	 * A save failure after a rotation says the secret did change; without a rotation it does not.
	 *
	 * @return void
	 */
	public function testASaveFailureNamesWhetherTheSecretWasRotated(): void {
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->exactly(2))->method('error')
			->with($this->stringContains('could not save'), ['credentialId' => 'cred-1']);

		$rotated = $this->updates(['secret' => 'fresh'])->update($this->existing(['provider' => 'github']), 'cred-1');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $rotated->getStatus());
		$this->assertSame(['message' => 'The secret was rotated, but the other changes could not be saved'], $rotated->getData());

		$plain = $this->updates(['name' => 'x'])->update($this->existing(['provider' => 'github']), 'cred-1');
		$this->assertSame(['message' => 'Unable to update credential'], $plain->getData());
	}
}
