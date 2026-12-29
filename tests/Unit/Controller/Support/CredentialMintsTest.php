<?php

/**
 * Unit tests for CredentialMints.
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

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialMints;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for CredentialMints: request validation, the organisation gate and the broker mint.
 */
class CredentialMintsTest extends TestCase {

	/**
	 * The broker.
	 *
	 * @var CredentialBrokerService&MockObject
	 */
	private CredentialBrokerService&MockObject $broker;

	/**
	 * The provider catalogue.
	 *
	 * @var ProviderCatalogueInterface&MockObject
	 */
	private ProviderCatalogueInterface&MockObject $catalogue;

	/**
	 * The tenancy service.
	 *
	 * @var TenancyInterface&MockObject
	 */
	private TenancyInterface&MockObject $tenancy;

	/**
	 * Mock the broker, the catalogue and the tenancy service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->broker    = $this->createMock(CredentialBrokerService::class);
		$this->catalogue = $this->createMock(ProviderCatalogueInterface::class);
		$this->tenancy   = $this->createMock(TenancyInterface::class);
		$this->catalogue->method('get')->willReturnCallback(
			static fn (string $provider): ?array => ($provider === 'github' ? ['id' => 'github'] : null)
		);
	}

	/**
	 * The mints over these request parameters.
	 *
	 * @param array                          $params   The request parameters.
	 * @param DeclaredProviderResolver|null  $declared The declared-provider resolver.
	 *
	 * @return CredentialMints
	 */
	private function mints(array $params, ?DeclaredProviderResolver $declared=null): CredentialMints {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => (array_key_exists($key, $params) === true ? $params[$key] : $default)
		);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$services = new CredentialControllerServices(
			session: $blank(ControllerSession::class),
			vault: new CredentialVault(
				objectService: $this->createMock(ObjectOperationsInterface::class),
				credentialStore: $this->createMock(CredentialStore::class),
				catalogue: $this->catalogue,
				broker: $this->broker,
				declared: $declared
			),
			tokens: new CredentialTokens(
				tokenService: $this->createMock(CredentialAppTokenServiceInterface::class),
				organisationService: $this->tenancy,
				shareDeriver: $this->createMock(SharePrincipalsInterface::class)
			),
			platform: new CredentialPlatform()
		);
		return new CredentialMints(services: $services, request: $request);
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
	 * A personal mint hands the broker the trimmed name, the owner, the metadata and the options, and answers 201.
	 *
	 * @return void
	 */
	public function testPersonalMintPassesEverythingToTheBroker(): void {
		$this->tenancy->expects($this->never())->method('isOrganisationAdmin');
		$this->broker->expects($this->once())->method('mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options): ObjectEntity {
				$this->assertSame('My key', $mint->name);
				$this->assertSame('github', $mint->provider);
				$this->assertSame('alice', $mint->owner);
				$this->assertSame(['kind' => 'oauth2', 'instanceBaseUrl' => 'https://git.example'], $mint->metadata);
				$this->assertSame(['mail', 'deck'], $options->allowedApps);
				$this->assertSame('s3cret', $options->secret());
				$this->assertSame('personal', $options->scope);
				$this->assertNull($options->organisation);
				return $this->saved(['id' => 'cred-1']);
			}
		);

		$response = $this->mints(
			[
				'name'            => '  My key  ',
				'provider'        => 'github',
				'secret'          => 's3cret',
				'allowedApps'     => ['mail', '', 42, 'deck'],
				'kind'            => ' oauth2 ',
				'instanceBaseUrl' => 'https://git.example',
				'status'          => '   ',
			]
		)->mintFor('alice');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['id' => 'cred-1'], $response->getData());
	}

	/**
	 * A secret that is not a string reaches the broker as null.
	 *
	 * @return void
	 */
	public function testANonStringSecretIsPassedAsNull(): void {
		$this->broker->expects($this->once())->method('mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options): ObjectEntity {
				$this->assertNull($options->secret());
				return $this->saved([]);
			}
		);
		$response = $this->mints(['name' => 'k', 'provider' => 'github', 'secret' => ['x']])->mintFor('alice');
		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	/**
	 * A blank name is a bad request and never reaches the broker.
	 *
	 * @return void
	 */
	public function testABlankNameIsABadRequest(): void {
		$this->broker->expects($this->never())->method('mintCredential');
		$response = $this->mints(['name' => '   ', 'provider' => 'github'])->mintFor('alice');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Invalid credential request'], $response->getData());
	}

	/**
	 * A provider that is neither reviewed nor declared is a bad request.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderIsABadRequest(): void {
		$this->broker->expects($this->never())->method('mintCredential');
		$response = $this->mints(['name' => 'k', 'provider' => 'nowhere'])->mintFor('alice');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	/**
	 * An admitted app-declared provider is usable only by its declaring app, whatever the request asked.
	 *
	 * @return void
	 */
	public function testADeclaredProviderNarrowsAllowedAppsToItsOrigin(): void {
		$declared = $this->createMock(DeclaredProviderResolver::class);
		$declared->method('isDeclaredIdentifier')->willReturn(true);
		$declared->method('resolve')->willReturn(['status' => DeclaredProviderResolver::STATUS_ADMITTED, 'origin' => 'pipelinq']);
		$this->broker->expects($this->once())->method('mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options): ObjectEntity {
				$this->assertSame('pipelinq:crm', $mint->provider);
				$this->assertSame(['pipelinq'], $options->allowedApps);
				return $this->saved([]);
			}
		);
		$response = $this->mints(['name' => 'k', 'provider' => 'pipelinq:crm', 'allowedApps' => ['mail']], $declared)->mintFor('alice');
		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	/**
	 * An organisation mint by an admin of the named organisation passes that organisation to the broker.
	 *
	 * @return void
	 */
	public function testAnOrganisationMintByAnAdminCarriesTheOrganisation(): void {
		$this->tenancy->expects($this->once())->method('isOrganisationAdmin')->with('org-9', 'alice')->willReturn(true);
		$this->broker->expects($this->once())->method('mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options): ObjectEntity {
				$this->assertSame('organisation', $options->scope);
				$this->assertSame('org-9', $options->organisation);
				return $this->saved(['id' => 'cred-2']);
			}
		);
		$response = $this->mints(['name' => 'k', 'provider' => 'github', 'scope' => ' Organisation ', 'organisation' => ' org-9 '])->mintFor('alice');
		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	/**
	 * Without a named organisation, the caller's active organisation is the one gated.
	 *
	 * @return void
	 */
	public function testAnOrganisationMintFallsBackToTheActiveOrganisation(): void {
		$organisation = new Organisation();
		$organisation->setUuid('org-active');
		$this->tenancy->method('getActiveOrganisation')->willReturn($organisation);
		$this->tenancy->expects($this->once())->method('isOrganisationAdmin')->with('org-active', 'alice')->willReturn(true);
		$this->broker->expects($this->once())->method('mintCredential')->willReturn($this->saved([]));
		$response = $this->mints(['name' => 'k', 'provider' => 'github', 'scope' => 'organisation'])->mintFor('alice');
		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	/**
	 * An organisation mint by a non-admin is forbidden and never reaches the broker.
	 *
	 * @return void
	 */
	public function testAnOrganisationMintByANonAdminIsForbidden(): void {
		$this->tenancy->method('isOrganisationAdmin')->willReturn(false);
		$this->broker->expects($this->never())->method('mintCredential');
		$response = $this->mints(['name' => 'k', 'provider' => 'github', 'scope' => 'organisation', 'organisation' => 'org-9'])->mintFor('alice');
		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Forbidden'], $response->getData());
	}

	/**
	 * An organisation mint with no organisation at all is a bad request.
	 *
	 * @return void
	 */
	public function testAnOrganisationMintWithoutAnyOrganisationIsABadRequest(): void {
		$this->tenancy->method('getActiveOrganisation')->willReturn(null);
		$this->broker->expects($this->never())->method('mintCredential');
		$response = $this->mints(['name' => 'k', 'provider' => 'github', 'scope' => 'organisation'])->mintFor('alice');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	/**
	 * A broker refusal is a 400, any other failure a 500, both with static messages.
	 *
	 * @return void
	 */
	public function testBrokerFailuresMapToStaticStatuses(): void {
		$this->broker->method('mintCredential')->willThrowException(new InvalidArgumentException('host rejected: internal detail'));
		$refused = $this->mints(['name' => 'k', 'provider' => 'github'])->mintFor('alice');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $refused->getStatus());
		$this->assertSame(['message' => 'Invalid credential request'], $refused->getData());

		$this->setUp();
		$this->broker->method('mintCredential')->willThrowException(new RuntimeException('db down'));
		$failed = $this->mints(['name' => 'k', 'provider' => 'github'])->mintFor('alice');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		$this->assertSame(['message' => 'Unable to create credential'], $failed->getData());
	}

	/**
	 * Only "organisation", in any case and spacing, selects organisation scope; anything else is personal.
	 *
	 * @return void
	 */
	public function testRequestedScopeDefaultsToPersonal(): void {
		$this->assertSame('personal', $this->mints([])->requestedScope());
		$this->assertSame('personal', $this->mints(['scope' => 'global'])->requestedScope());
		$this->assertSame('organisation', $this->mints(['scope' => '  ORGANISATION '])->requestedScope());
	}
}
