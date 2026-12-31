<?php

/**
 * CredentialControllerOrganisationTest — the organisation CRUD + listing gate (D4).
 *
 * Pins: only an organisation administrator (or NC admin) may create an
 * organisation credential (a member is denied); the organisation defaults to the
 * caller's active organisation when omitted; the secret is written to the vault
 * under the 'organisation' scope; a member lists the active organisation's
 * credential metadata with no secret; and the PERSONAL create path is unchanged
 * (no scope/organisation fields, no admin gate, 'personal' vault scope).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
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
 * @spec openspec/specs/credential-broker/spec.md#organisation-credential-administration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\CredentialControllerFactory;
use OCA\OpenRegister\Controller\CredentialController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenService;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver;
use OCP\AppFramework\Http;
use OCP\Http\Client\IClientService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

#[UsesClass(\OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class)]
#[CoversClass(\OCA\OpenRegister\Controller\CredentialController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\CredentialOrganisationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialVault::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialTokens::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerTokenBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialBrokerCalls::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialListing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialManagementGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialMints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialOrganisationGate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialProviderAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialRequestParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialRequestValues::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialServiceParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialGuardParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialMinting::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
class CredentialControllerOrganisationTest extends TestCase {
	private const ACTIVE_ORG = 'org-active-uuid';

	/** @var array<string, mixed>|null Captured saveObject() payload. */
	private ?array $savedObject = null;

	/** @var ObjectService&\PHPUnit\Framework\MockObject\MockObject */
	private $objectService;

	/** @var CredentialStore&\PHPUnit\Framework\MockObject\MockObject */
	private $store;

	/** @var OrganisationService&\PHPUnit\Framework\MockObject\MockObject */
	private $orgService;

	protected function setUp(): void {
		$this->savedObject = null;
		$this->objectService = $this->createMock(ObjectService::class);
		$this->store = $this->createMock(CredentialStore::class);
		$this->orgService = $this->createMock(OrganisationService::class);
	}

	public function testOrgAdminCreatesOrganisationCredential(): void {
		$this->orgService->method('isOrganisationAdmin')
			->with('org-target', 'admin-uid')->willReturn(true);

		$this->stubSaveObject(uuid: 'new-cred-uuid');
		// The secret is written under the 'organisation' vault scope.
		$this->store->expects($this->once())->method('put')
			->with('new-cred-uuid', 'org-secret', 'organisation');

		$controller = $this->makeController(
			uid: 'admin-uid',
			params: [
				'name' => 'Tender GitHub',
				'provider' => 'github',
				'secret' => 'org-secret',
				'scope' => 'organisation',
				'organisation' => 'org-target',
			]
		);

		$response = $controller->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('organisation', $this->savedObject['scope']);
		$this->assertSame('org-target', $this->savedObject['organisation']);
		// Owner records the provisioning admin for attribution.
		$this->assertSame('admin-uid', $this->savedObject['owner']);
	}

	public function testNonAdminMemberCannotCreateOrganisationCredential(): void {
		$this->orgService->method('isOrganisationAdmin')->willReturn(false);

		$this->objectService->expects($this->never())->method('saveObject');
		$this->store->expects($this->never())->method('put');

		$controller = $this->makeController(
			uid: 'member-uid',
			params: [
				'name' => 'Tender GitHub',
				'provider' => 'github',
				'secret' => 'org-secret',
				'scope' => 'organisation',
				'organisation' => 'org-target',
			]
		);

		$response = $controller->create();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testOrganisationDefaultsToActiveOrganisation(): void {
		// A real Organisation — getUuid()/setUuid() are magic Entity accessors that
		// cannot be stubbed on a mock.
		$activeOrg = new Organisation();
		$activeOrg->setUuid(self::ACTIVE_ORG);
		$this->orgService->method('getActiveOrganisation')->willReturn($activeOrg);

		// The admin gate must be evaluated against the DEFAULTED active org.
		$this->orgService->expects($this->once())->method('isOrganisationAdmin')
			->with(self::ACTIVE_ORG, 'admin-uid')->willReturn(true);

		$this->stubSaveObject(uuid: 'new-cred-uuid');

		$controller = $this->makeController(
			uid: 'admin-uid',
			params: [
				'name' => 'Tender GitHub',
				'provider' => 'github',
				'secret' => 'org-secret',
				'scope' => 'organisation',
			]
		);

		$response = $controller->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(self::ACTIVE_ORG, $this->savedObject['organisation']);
	}

	public function testPersonalCreateIsUnchanged(): void {
		// A personal create never consults the organisation admin gate.
		$this->orgService->expects($this->never())->method('isOrganisationAdmin');
		$this->stubSaveObject(uuid: 'personal-uuid');
		$this->store->expects($this->once())->method('put')
			->with('personal-uuid', 'my-secret', 'personal');

		$controller = $this->makeController(
			uid: 'alice',
			params: [
				'name' => 'My GitHub',
				'provider' => 'github',
				'secret' => 'my-secret',
			]
		);

		$response = $controller->create();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame('alice', $this->savedObject['owner']);
		$this->assertArrayNotHasKey('scope', $this->savedObject);
		$this->assertArrayNotHasKey('organisation', $this->savedObject);
	}

	public function testIndexOrganisationListsActiveOrgMetadataWithoutSecrets(): void {
		// A real Organisation — getUuid()/setUuid() are magic Entity accessors that
		// cannot be stubbed on a mock.
		$activeOrg = new Organisation();
		$activeOrg->setUuid(self::ACTIVE_ORG);
		$this->orgService->method('getActiveOrganisation')->willReturn($activeOrg);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('findAll')->willReturn(
			[
				$this->credential(['scope' => 'organisation', 'organisation' => self::ACTIVE_ORG, 'name' => 'Active org cred'], 'admin-uid'),
				$this->credential(['scope' => 'organisation', 'organisation' => 'other-org', 'name' => 'Other org cred'], 'admin-uid'),
				$this->credential(['name' => 'A personal cred'], 'member-uid'),
			]
		);

		$controller = $this->makeController(uid: 'member-uid', params: ['scope' => 'organisation']);

		$response = $controller->index();
		$body = $response->getData();

		$this->assertCount(1, $body['results']);
		$this->assertSame('Active org cred', $body['results'][0]['name']);
		// No secret value is ever present in listed metadata.
		$this->assertStringNotContainsString('secret', strtolower(json_encode($body['results'])));
	}

	/**
	 * The picker's list: every organisation the caller may manage, the active one flagged.
	 *
	 * Fails on the old code: there was no such endpoint.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	public function testOrganisationsListsWhatTheCallerMayManageWithTheActiveOneFlagged(): void {
		$active = new Organisation();
		$active->setUuid(self::ACTIVE_ORG);
		$active->setName('Active municipality');
		$other = new Organisation();
		$other->setUuid('org-other');
		$other->setName('Other municipality');

		$this->orgService->method('getActiveOrganisation')->willReturn($active);
		$this->orgService->expects($this->once())->method('getManageableOrganisations')
			->with('admin-uid')->willReturn([$active, $other]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin-uid');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$controller = new \OCA\OpenRegister\Controller\CredentialOrganisationController(
			'openregister',
			$this->createMock(IRequest::class),
			$session,
			$this->orgService
		);
		$body = $controller->index()->getData();

		$this->assertSame(
			[
				['uuid' => self::ACTIVE_ORG, 'name' => 'Active municipality', 'active' => true],
				['uuid' => 'org-other', 'name' => 'Other municipality', 'active' => false],
			],
			$body['results']
		);
	}

	/**
	 * Listing a CHOSEN organisation's credentials: allowed for a caller with access to it.
	 *
	 * Fails on the old code: the `organisation` param was ignored and the active
	 * organisation's credential came back instead.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	public function testIndexOrganisationListsTheChosenOrganisation(): void {
		$active = new Organisation();
		$active->setUuid(self::ACTIVE_ORG);
		$this->orgService->method('getActiveOrganisation')->willReturn($active);
		$this->orgService->expects($this->once())->method('userHasAccessToOrganisation')
			->with('org-other', 'admin-uid')->willReturn(true);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('findAll')->willReturn(
			[
				$this->credential(['scope' => 'organisation', 'organisation' => self::ACTIVE_ORG, 'name' => 'Active org cred'], 'admin-uid'),
				$this->credential(['scope' => 'organisation', 'organisation' => 'org-other', 'name' => 'Other org cred'], 'admin-uid'),
			]
		);

		$body = $this->makeController(uid: 'admin-uid', params: ['scope' => 'organisation', 'organisation' => 'org-other'])->index()->getData();

		$this->assertCount(1, $body['results']);
		$this->assertSame('Other org cred', $body['results'][0]['name']);
	}

	/**
	 * Listing an organisation the caller has no access to is refused, never trusted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	public function testIndexOrganisationRefusesAnOrganisationTheCallerCannotSee(): void {
		$this->orgService->method('userHasAccessToOrganisation')->with('org-foreign', 'member-uid')->willReturn(false);
		$this->objectService->expects($this->never())->method('findAll');

		$response = $this->makeController(uid: 'member-uid', params: ['scope' => 'organisation', 'organisation' => 'org-foreign'])->index();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testDeleteOrganisationCredentialRequiresAdmin(): void {
		$entity = $this->credential(['scope' => 'organisation', 'organisation' => 'org-target'], 'admin-uid');
		$entity->setUuid('cred-uuid');
		$this->objectService->method('find')->willReturn($entity);

		$this->orgService->method('isOrganisationAdmin')
			->with('org-target', 'member-uid')->willReturn(false);

		$this->objectService->expects($this->never())->method('deleteObject');
		$this->store->expects($this->never())->method('delete');

		$controller = $this->makeController(uid: 'member-uid', params: []);

		$response = $controller->destroy('cred-uuid');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	/**
	 * Updating (PUT) an organisation credential is behind the same org-admin
	 * gate as delete: a member who is not an organisation admin is refused
	 * before any write.
	 *
	 * @return void
	 */
	public function testUpdateOrganisationCredentialRequiresAdmin(): void {
		$entity = $this->credential(['scope' => 'organisation', 'organisation' => 'org-target'], 'admin-uid');
		$entity->setUuid('cred-uuid');
		$this->objectService->method('find')->willReturn($entity);

		$this->orgService->method('isOrganisationAdmin')
			->with('org-target', 'member-uid')->willReturn(false);

		$this->objectService->expects($this->never())->method('saveObject');

		$controller = $this->makeController(uid: 'member-uid', params: ['title' => 'Renamed']);

		$response = $controller->update('cred-uuid');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	/**
	 * A real ObjectEntity carrying a property bag (magic accessors can't be stubbed).
	 *
	 * @param array<string, mixed> $data The credential property bag.
	 * @param string $owner The @self owner uid.
	 */
	private function credential(array $data, string $owner): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setOwner($owner);
		$entity->setObject($data);
		return $entity;
	}

	/**
	 * Stub saveObject() to capture the payload and return an entity with the uuid.
	 *
	 * @param string $uuid The uuid the saved entity reports.
	 */
	private function stubSaveObject(string $uuid): void {
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($uuid): ObjectEntity {
				$this->savedObject = $object;
				$entity = new ObjectEntity();
				$entity->setUuid($uuid);
				$entity->setObject($object);
				return $entity;
			}
		);
	}

	/**
	 * Build a controller with a mocked session, request, and collaborators.
	 *
	 * @param string $uid The session user's UID.
	 * @param array<string, mixed> $params The request params.
	 */
	private function makeController(string $uid, array $params): CredentialController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn(['identifier' => 'github', 'baseUrl' => 'https://api.github.com']);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($params) {
				return array_key_exists($key, $params) ? $params[$key] : $default;
			}
		);

		// A REAL broker over the same mocked ObjectService / CredentialStore: create()
		// now mints through CredentialBrokerService::mint(), so a mocked broker would
		// silently swallow the save + vault write these tests assert on. The controller
		// behaviour under test (the D4 admin gate, the persisted property bag, the vault
		// scope) is unchanged — only the seam the call travels through moved.
		$broker = new CredentialBrokerService(
			sources: new CredentialSources(
				objectService: $this->objectService,
				credentialStore: $this->store,
				catalogue: $catalogue
			),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $this->orgService
			),
			outbound: new CredentialOutbound(
				clientService: $this->createMock(IClientService::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		return CredentialControllerFactory::create(
			$request,
			$session,
			$this->createMock(IGroupManager::class),
			$this->objectService,
			$this->store,
			$catalogue,
			$broker,
			$this->createMock(CredentialAppTokenService::class),
			$this->orgService,
			new SharePrincipalDeriver(),
			$this->createMock(\Psr\Log\LoggerInterface::class)
		);
	}
}//end class
