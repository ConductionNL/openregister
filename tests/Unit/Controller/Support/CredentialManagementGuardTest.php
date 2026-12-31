<?php

/**
 * CredentialManagementGuard: a personal credential is managed by its owner, an
 * organisation credential by an administrator of its organisation, and every
 * refusal is the same 403.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialManagementGuard;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

#[CoversClass(CredentialManagementGuard::class)]
#[UsesClass(CredentialControllerServices::class)]
#[UsesClass(CredentialVault::class)]
#[UsesClass(CredentialTokens::class)]
#[UsesClass(CredentialPlatform::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectFindOptions::class)]
#[UsesClass(WriteCause::class)]
final class CredentialManagementGuardTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private TenancyInterface&MockObject $tenancy;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->tenancy = $this->createMock(TenancyInterface::class);
	}

	private function guard(): CredentialManagementGuard {
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$services = new CredentialControllerServices(
			session: $blank(ControllerSession::class),
			vault: new CredentialVault(
				objectService: $this->objects,
				credentialStore: $this->createMock(CredentialStore::class),
				catalogue: $this->createMock(ProviderCatalogueInterface::class),
				broker: $blank(CredentialBrokerService::class)
			),
			tokens: new CredentialTokens(
				tokenService: $this->createMock(CredentialAppTokenServiceInterface::class),
				organisationService: $this->tenancy,
				shareDeriver: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface::class),
			),
			platform: new CredentialPlatform()
		);
		return new CredentialManagementGuard(services: $services);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function credential(string $uuid, ?string $owner, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setOwner($owner);
		$entity->setObject($data);
		return $entity;
	}

	private function loads(ObjectEntity $entity): void {
		$this->objects->method('find')->willReturn($entity);
	}

	private function assertForbidden(mixed $result): void {
		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());
		$this->assertSame(['message' => 'Forbidden'], $result->getData());
	}

	public function testAnAnonymousCallerIsUnauthorisedWithoutALookup(): void {
		$this->objects->expects($this->never())->method('find');

		$result = $this->guard()->ensureManageable(id: 'cred-1', uid: null);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());
	}

	public function testTheOwnerManagesAPersonalCredential(): void {
		$credential = $this->credential(uuid: 'cred-1', owner: 'alice', data: ['name' => 'Mail']);
		$this->objects->expects($this->once())->method('find')->with(
			'cred-1',
			$this->callback(
				static fn (ObjectFindOptions $options): bool => $options->register === CredentialBrokerStoreInterface::REGISTER
					&& $options->schema === CredentialBrokerStoreInterface::SCHEMA
			),
			false
		)->willReturn($credential);

		$this->assertSame($credential, $this->guard()->ensureManageable(id: 'cred-1', uid: 'alice'));
	}

	public function testSomebodyElseIsRefusedAPersonalCredential(): void {
		$this->loads(entity: $this->credential(uuid: 'cred-1', owner: 'alice', data: ['scope' => 'personal']));

		$this->assertForbidden(result: $this->guard()->ensureManageable(id: 'cred-1', uid: 'bob'));
	}

	public function testAMissingCredentialGetsTheSameForbidden(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('not found'));

		$this->assertForbidden(result: $this->guard()->ensureManageable(id: 'cred-404', uid: 'alice'));
	}

	public function testACredentialWithoutAUuidIsRefusedEvenToItsOwner(): void {
		$this->loads(entity: $this->credential(uuid: '', owner: 'alice', data: []));

		$this->assertForbidden(result: $this->guard()->ensureManageable(id: 'cred-1', uid: 'alice'));
	}

	public function testAnOrganisationAdministratorManagesAnOrganisationCredential(): void {
		$credential = $this->credential(uuid: 'cred-1', owner: 'alice', data: ['scope' => 'organisation', 'organisation' => 'org-1']);
		$this->loads(entity: $credential);
		$this->tenancy->expects($this->once())->method('isOrganisationAdmin')->with('org-1', 'carol')->willReturn(true);

		$this->assertSame($credential, $this->guard()->ensureManageable(id: 'cred-1', uid: 'carol'));
	}

	public function testTheOwnerIsRefusedAnOrganisationCredentialWhenNotItsAdministrator(): void {
		$this->loads(entity: $this->credential(uuid: 'cred-1', owner: 'alice', data: ['scope' => 'organisation', 'organisation' => 'org-1']));
		$this->tenancy->method('isOrganisationAdmin')->willReturn(false);

		$this->assertForbidden(result: $this->guard()->ensureManageable(id: 'cred-1', uid: 'alice'));
	}

	public function testAnOrganisationCredentialWithoutAnOrganisationIsRefused(): void {
		$this->loads(entity: $this->credential(uuid: 'cred-1', owner: 'alice', data: ['scope' => 'organisation']));
		$this->tenancy->expects($this->never())->method('isOrganisationAdmin');

		$this->assertForbidden(result: $this->guard()->ensureManageable(id: 'cred-1', uid: 'alice'));
	}

	public function testScopeOfDefaultsToPersonal(): void {
		$guard = $this->guard();

		$this->assertSame('organisation', $guard->scopeOf(data: ['scope' => 'organisation']));
		$this->assertSame('personal', $guard->scopeOf(data: ['scope' => 'personal']));
		$this->assertSame('personal', $guard->scopeOf(data: []));
		$this->assertSame('personal', $guard->scopeOf(data: ['scope' => 'Organisation']));
		$this->assertSame('personal', $guard->scopeOf(data: ['scope' => 'team']));
	}
}
