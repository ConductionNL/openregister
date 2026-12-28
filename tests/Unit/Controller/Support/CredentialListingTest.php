<?php

/**
 * CredentialListing: which stored credentials a user's list shows.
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
 * @spec exclude Unit test of the credential list endpoints support (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialListing;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Controller\Support\CredentialVaultCatalogue;
use OCA\OpenRegister\Controller\Support\CredentialVaultProviders;
use OCA\OpenRegister\Controller\Support\CredentialVaultStore;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for CredentialListing.
 */
class CredentialListingTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The organisation service.
	 *
	 * @var TenancyInterface&MockObject
	 */
	private TenancyInterface&MockObject $organisations;

	/**
	 * Mock the object and organisation services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects       = $this->createMock(ObjectOperationsInterface::class);
		$this->organisations = $this->createMock(TenancyInterface::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
	}

	/**
	 * The listing over a request carrying these parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return CredentialListing
	 */
	private function listing(array $params=[]): CredentialListing {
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
					credentialStore: $this->createMock(CredentialStore::class)
				),
				providers: new CredentialVaultProviders(
					catalogue: new CredentialVaultCatalogue(
						catalogue: $this->createMock(ProviderCatalogueInterface::class),
						broker: $blank(CredentialBrokerService::class)
					)
				)
			),
			tokens: new CredentialTokens(
				tokenService: $this->createMock(CredentialAppTokenServiceInterface::class),
				organisationService: $this->organisations,
				shareDeriver: $this->createMock(SharePrincipalsInterface::class)
			),
			platform: new CredentialPlatform()
		);
		return new CredentialListing(services: $services, request: $request);
	}

	/**
	 * A stored credential object serialising to $data.
	 *
	 * @param array $data The serialised object.
	 *
	 * @return \JsonSerializable
	 */
	private function stored(array $data): \JsonSerializable {
		return new class($data) implements \JsonSerializable {
			/**
			 * @param array $data The serialised object.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}

	/**
	 * The four stored credentials the tests list.
	 *
	 * @return array
	 */
	private function all(): array {
		return [
			$this->stored(['id' => 1, '@self' => ['owner' => 'alice']]),
			$this->stored(['id' => 2, 'scope' => 'personal', '@self' => ['owner' => 'bob']]),
			$this->stored(['id' => 3, 'scope' => 'organisation', 'organisation' => 'org-1', '@self' => ['owner' => 'alice']]),
			$this->stored(['id' => 4, 'scope' => 'organisation', 'organisation' => 'org-2', '@self' => ['owner' => 'alice']]),
		];
	}

	/**
	 * The list reads the credential register and schema.
	 *
	 * @return void
	 */
	public function testListCredentialObjectsReadsTheCredentialSchema(): void {
		$this->objects->expects($this->once())->method('setRegister')->with(CredentialBrokerService::REGISTER);
		$this->objects->expects($this->once())->method('setSchema')->with(CredentialBrokerService::SCHEMA);
		$this->objects->method('findAll')->willReturn(['x']);
		$this->assertSame(['x'], $this->listing()->listCredentialObjects());
	}

	/**
	 * A failing read is a generic 500, without the cause.
	 *
	 * @return void
	 */
	public function testListCredentialObjectsFailureIsA500(): void {
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$response = $this->listing()->listCredentialObjects();
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Unable to list credentials'], $response->getData());
	}

	/**
	 * Only the user's own personal credentials are listed; unscoped ones count as personal.
	 *
	 * @return void
	 */
	public function testOwnPersonal(): void {
		$own = $this->listing()->ownPersonal($this->all(), 'alice');
		$this->assertSame([1], array_column($own, 'id'));
		$this->assertSame([2], array_column($this->listing()->ownPersonal($this->all(), 'bob'), 'id'));
	}

	/**
	 * Without a requested organisation, the active one's credentials are listed.
	 *
	 * @return void
	 */
	public function testIndexOrganisationUsesTheActiveOrganisation(): void {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$this->organisations->method('getActiveOrganisation')->willReturn($organisation);
		$this->objects->method('findAll')->willReturn($this->all());
		$response = $this->listing()->indexOrganisation('alice');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([3], array_column($response->getData()['results'], 'id'));
	}

	/**
	 * No active organisation lists nothing and reads nothing.
	 *
	 * @return void
	 */
	public function testIndexOrganisationWithoutAnOrganisationIsEmpty(): void {
		$this->organisations->method('getActiveOrganisation')->willReturn(null);
		$this->objects->expects($this->never())->method('findAll');
		$this->assertSame(['results' => []], $this->listing()->indexOrganisation('alice')->getData());
	}

	/**
	 * A requested organisation the user belongs to is listed; one they do not is a 403.
	 *
	 * @return void
	 */
	public function testIndexOrganisationChecksARequestedOrganisation(): void {
		$this->organisations->method('userHasAccessToOrganisation')->willReturnCallback(
			static fn (string $organisationUuid, string $userId): bool => $organisationUuid === 'org-2' && $userId === 'alice'
		);
		$this->objects->method('findAll')->willReturn($this->all());
		$allowed = $this->listing(['organisation' => ' org-2 '])->indexOrganisation('alice');
		$this->assertSame([4], array_column($allowed->getData()['results'], 'id'));
		$refused = $this->listing(['organisation' => 'org-1'])->indexOrganisation('alice');
		$this->assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		$this->assertSame(['message' => 'Forbidden'], $refused->getData());
	}

	/**
	 * A failing read while listing an organisation is the 500.
	 *
	 * @return void
	 */
	public function testIndexOrganisationPassesAReadFailureOn(): void {
		$this->organisations->method('userHasAccessToOrganisation')->willReturn(true);
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db down'));
		$response = $this->listing(['organisation' => 'org-1'])->indexOrganisation('alice');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}
}
