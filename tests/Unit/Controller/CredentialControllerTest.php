<?php

/**
 * CredentialControllerTest — the session-authenticated browser broker endpoint.
 *
 * Exercises CredentialController::sessionBrokerRequest() end-to-end against a REAL
 * CredentialBrokerService wired with mocked collaborators, so the four ordered broker
 * guards actually fire. The controller and the broker share ONE IUserSession mock: this
 * proves the owner IDOR guard evaluates against the current SESSION user on the session
 * path (a user must not be able to use a credential they do not own), and that the stored
 * secret never appears in any response body.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\CredentialControllerFactory;
use OCA\OpenRegister\Controller\CredentialController;
use OCA\OpenRegister\Db\ObjectEntity;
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
use OCP\AppFramework\Http\JSONResponse;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

#[CoversClass(\OCA\OpenRegister\Controller\CredentialController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialVault::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\CredentialTokens::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialUpdateRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialUpdateTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialUpdateRequests::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerTokenBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Event\CredentialReferencesEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerSessionNonce::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialReferences::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialCaller::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialBrokerCalls::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialDataWrites::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialDeletion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialManagementGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialProviderAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialRequestParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialRequestValues::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialServiceParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialShareRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\CredentialUpdates::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\BrokerCallDispatch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\BrokerCallGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\BrokerCallPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\BrokerHttpCall::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialGuardParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialKind::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialProviderGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSecretReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialShareAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
class CredentialControllerTest extends TestCase {

	/** @var integer How many times update() saved the credential object. */
	private int $saves = 0;

	/** @var array<int, array{message: string, context: array<string, mixed>}> Every error the controller logged. */
	private array $errors = [];

	/** @var array<int, string|null> The uuid of every save and delete of the credential object. */
	private array $writtenUuids = [];

	/** @var array<string, mixed>|null The options of the last outbound request. */
	private ?array $clientOptions = null;

	protected function setUp(): void {
		$this->saves = 0;
		$this->errors = [];
		$this->writtenUuids = [];
	}
	/**
	 * The github catalogue entry used across the happy-path tests.
	 *
	 * @return array<string, mixed>
	 */
	private function githubProvider(): array {
		return [
			'identifier' => 'github',
			'baseUrl' => 'https://api.github.com',
			'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'],
			'allowRules' => [
				['method' => 'GET', 'pathPattern' => '/repos/*'],
			],
		];
	}//end githubProvider()

	/**
	 * Build a CredentialController whose broker is a REAL CredentialBrokerService wired
	 * with mocked collaborators. The controller and the broker share one IUserSession
	 * mock so the owner guard evaluates against the session user on the session path.
	 *
	 * @param string|null $sessionUid The session user's UID, or null for anonymous.
	 * @param string $ownerUid The credential owner's UID.
	 * @param array<string, mixed> $credData The credential object's property bag.
	 * @param array<string,mixed>|null $provider The catalogue provider entry, or null.
	 * @param string|null $secret The stored secret, or null.
	 * @param bool $clientThrows Whether the outbound client throws (upstream failure).
	 * @param array<string, mixed> $params The request body params (appId, method, path, headers, body).
	 *
	 * @return CredentialController The wired controller.
	 */
	private function makeController(
		?string $sessionUid,
		string $ownerUid,
		array $credData,
		?array $provider,
		?string $secret,
		bool $clientThrows,
		array $params,
		?\OCA\OpenRegister\Service\Credential\BrokerSessionNonce $nonce = null,
		?\Psr\Log\LoggerInterface $logger = null,
	): CredentialController {
		// Shared session — feeds BOTH the controller's currentUid() and the broker's owner guard.
		$session = $this->createMock(IUserSession::class);
		if ($sessionUid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
			$session->method('getUser')->willReturn($user);
		}

		// A real ObjectEntity — getOwner()/jsonSerialize() are magic accessors.
		$entity = new ObjectEntity();
		$entity->setUuid('cred-1');
		$entity->setOwner($ownerUid);
		$entity->setObject($credData);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn($secret);

		$client = $this->createMock(IClient::class);
		if ($clientThrows === true) {
			$client->method('request')->willThrowException(new RuntimeException('boom'));
		} else {
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn(200);
			$response->method('getHeaders')->willReturn(['Content-Type' => ['application/json']]);
			$response->method('getBody')->willReturn('{"full_name":"Conduction/openregister"}');
			$client->method('request')->willReturnCallback(
				function (string $method, string $uri, array $options = []) use ($response): IResponse {
					$this->clientOptions = $options;
					return $response;
				}
			);
		}

		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$broker = new CredentialBrokerService(
			sources: new CredentialSources(
				objectService: $objectService,
				credentialStore: $store,
				catalogue: $catalogue
			),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class)
			),
			outbound: new CredentialOutbound(
				clientService: $clientService,
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($params) {
				return array_key_exists($key, $params) ? $params[$key] : $default;
			}
		);

		return CredentialControllerFactory::create(
			$request,
			$session,
			$this->createMock(IGroupManager::class),
			$objectService,
			$store,
			$catalogue,
			$broker,
			$this->createMock(CredentialAppTokenService::class),
			$this->createMock(OrganisationService::class),
			new SharePrincipalDeriver(),
			$logger ?? $this->createMock(\Psr\Log\LoggerInterface::class),
			nonce: $nonce
		);
	}//end makeController()

	/**
	 * Owner + allowed app + allowed method/path → returns the broker result.
	 */
	public function testSessionOwnerAllowedAppReturnsBrokerResult(): void {
		$controller = $this->makeController(
			'alice',
			'alice',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SECRET123',
			false,
			['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');
		$data = $response->getData();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(200, $data['status']);
		$this->assertStringContainsString('full_name', $data['body']);
	}//end testSessionOwnerAllowedAppReturnsBrokerResult()

	/**
	 * Not the owner → owner IDOR guard denies → 403 (proves the session identity feeds the guard).
	 */
	public function testNonOwnerRejectedByOwnerGuard(): void {
		$controller = $this->makeController(
			'alice',
			'bob',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SECRET123',
			false,
			['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Request not permitted'], $response->getData());
	}//end testNonOwnerRejectedByOwnerGuard()

	/**
	 * appId not in allowedApps → allowed-app guard denies → 403.
	 */
	public function testAppNotAllowedRejected(): void {
		$controller = $this->makeController(
			'alice',
			'alice',
			['provider' => 'github', 'allowedApps' => ['someoneelse']],
			$this->githubProvider(),
			'SECRET123',
			false,
			['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Request not permitted'], $response->getData());
	}//end testAppNotAllowedRejected()

	/**
	 * Empty appId in the body → 403 before the broker is ever consulted.
	 */
	public function testEmptyAppIdRejected(): void {
		$controller = $this->makeController(
			'alice',
			'alice',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SECRET123',
			false,
			['appId' => '', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Request not permitted'], $response->getData());
	}//end testEmptyAppIdRejected()

	/**
	 * Disallowed method/path → allow-rule guard denies → 403.
	 */
	public function testDisallowedMethodPathRejected(): void {
		$controller = $this->makeController(
			'alice',
			'alice',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SECRET123',
			false,
			// DELETE is not in the github allow-rules.
			['appId' => 'hermiq', 'method' => 'DELETE', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'Request not permitted'], $response->getData());
	}//end testDisallowedMethodPathRejected()

	/**
	 * No session user → 401 before the broker is ever consulted.
	 */
	public function testNoSessionRejected(): void {
		$controller = $this->makeController(
			null,
			'alice',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SECRET123',
			false,
			['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Unauthorized'], $response->getData());
	}//end testNoSessionRejected()

	/**
	 * Transport-level upstream failure → broker throws CredentialUpstreamException → 502.
	 */
	public function testUpstreamFailureMapsTo502(): void {
		$controller = $this->makeController(
			'alice',
			'alice',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SECRET123',
			true,
			['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertSame(['message' => 'Upstream request failed'], $response->getData());
	}//end testUpstreamFailureMapsTo502()

	/**
	 * The stored secret never appears in any response body (happy path).
	 */
	public function testSecretNeverAppearsInResponse(): void {
		$controller = $this->makeController(
			'alice',
			'alice',
			['provider' => 'github', 'allowedApps' => ['hermiq']],
			$this->githubProvider(),
			'SUPERSECRETTOKEN',
			false,
			['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister']
		);

		$response = $controller->sessionBrokerRequest('cred-1');
		$encoded = json_encode($response->getData());

		$this->assertIsString($encoded);
		$this->assertStringNotContainsString('SUPERSECRETTOKEN', $encoded);
	}//end testSecretNeverAppearsInResponse()

	/**
	 * PUT /api/credentials/{id} is the ROTATION path — it writes to the vault
	 * directly, bypassing CredentialBrokerService::mint() entirely, so it needs
	 * its own trim (credential-broker-upstream-diagnostics D3). Pins the exact
	 * incident: a secret rotated with a trailing newline must reach the vault
	 * trimmed, not byte-for-byte.
	 */
	public function testUpdateTrimsTrailingWhitespaceFromARotatedSecret(): void {
		$capturedSecret = null;
		$store = $this->createMock(CredentialStore::class);
		$store->method('put')->willReturnCallback(
			function (string $uuid, string $secret, string $scope) use (&$capturedSecret) {
				$capturedSecret = $secret;
			}
		);

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: ['secret' => "gho_rotated\n"],
			store: $store
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('gho_rotated', $capturedSecret);
	}//end testUpdateTrimsTrailingWhitespaceFromARotatedSecret()

	/**
	 * A whitespace-only rotated secret trims to '' and is treated as "no
	 * rotation requested" — the vault is never touched.
	 */
	public function testUpdateWithWhitespaceOnlySecretNeverTouchesTheVault(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('put');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: ['secret' => "  \n\t "],
			store: $store
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testUpdateWithWhitespaceOnlySecretNeverTouchesTheVault()

	/**
	 * A vault fault during a rotation answers a static 500 rather than escaping to
	 * Nextcloud's handler, whose trace log would carry the rotated secret. The
	 * secret is written first, so nothing else was saved either, and the fault's
	 * class reaches the log.
	 */
	public function testAFailedRotationChangesNothingAndIsLogged(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('put')->willThrowException(new \RuntimeException('the vault is down'));

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: ['name' => 'Renamed', 'secret' => 'gho_rotated'],
			store: $store
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Unable to update credential'], $response->getData());
		$this->assertSame(0, $this->saves, 'the metadata is not saved when the secret could not be');
		$this->assertCount(1, $this->errors);
		$this->assertStringContainsString('RuntimeException', $this->errors[0]['message']);
		$this->assertStringNotContainsString('gho_rotated', $this->errors[0]['message']);
		$this->assertSame(['credentialId' => 'cred-1'], $this->errors[0]['context'], 'no exception in the context: its trace holds the secret');
	}//end testAFailedRotationChangesNothingAndIsLogged()

	/**
	 * When the metadata cannot be saved after the secret was rotated, the answer
	 * says the secret did change, so it agrees with what is stored.
	 */
	public function testAFailedSaveAfterARotationSaysTheSecretChanged(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('put');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: ['name' => 'Renamed', 'secret' => 'gho_rotated'],
			store: $store,
			saveFails: true
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(
			['message' => 'The secret was rotated, but the other changes could not be saved'],
			$response->getData()
		);
		$this->assertCount(1, $this->errors);
		$this->assertSame(['credentialId' => 'cred-1'], $this->errors[0]['context'], 'no exception in the context: its trace holds the secret');
	}//end testAFailedSaveAfterARotationSaysTheSecretChanged()

	/**
	 * A failed save without a rotation says nothing changed, because nothing did.
	 */
	public function testAFailedSaveWithoutARotationSaysNothingChanged(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('put');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: ['name' => 'Renamed'],
			store: $store,
			saveFails: true
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Unable to update credential'], $response->getData());
		$this->assertCount(1, $this->errors);
		$this->assertSame(['credentialId' => 'cred-1'], $this->errors[0]['context']);
	}//end testAFailedSaveWithoutARotationSaysNothingChanged()

	/**
	 * Requests whose metadata breaks a schema length bound.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function outOfBoundsUpdates(): array {
		return [
			'a 256-character name'             => [['name' => str_repeat('a', 256)]],
			'a 65-character allowed app'       => [['allowedApps' => ['hermiq', str_repeat('a', 65)]]],
			'256 multibyte characters of name' => [['name' => str_repeat('é', 256)]],
			'a 65-character multibyte app'     => [['allowedApps' => [str_repeat('é', 65)]]],
		];
	}//end outOfBoundsUpdates()

	/**
	 * The save is where the schema validates, and the secret is written before it.
	 * A request the schema would refuse is answered 400 before anything is written,
	 * so it never rotates the secret.
	 *
	 * @param array<string, mixed> $params The metadata the request carries.
	 */
	#[DataProvider('outOfBoundsUpdates')]
	public function testAnUpdateTheSchemaWouldRefuseRotatesNothing(array $params): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('put');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: array_merge($params, ['secret' => 'gho_rotated']),
			store: $store
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Invalid credential request'], $response->getData());
		$this->assertSame(0, $this->saves);
	}//end testAnUpdateTheSchemaWouldRefuseRotatesNothing()

	/**
	 * Metadata exactly at the bounds, counted in characters rather than bytes, is
	 * accepted and rotates the secret.
	 */
	public function testAnUpdateAtTheBoundsIsAccepted(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('put');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: [
				'name'        => str_repeat('é', 255),
				'allowedApps' => [str_repeat('é', 64)],
				'secret'      => 'gho_rotated',
			],
			store: $store
		);

		$response = $controller->update('cred-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $this->saves);
	}//end testAnUpdateAtTheBoundsIsAccepted()

	/**
	 * Build a CredentialController for exercising update() — an owned personal
	 * credential, a stub saveObject() that echoes the merged property bag back,
	 * and a caller-supplied CredentialStore mock to assert the vault write.
	 *
	 * @param string $ownerUid The session/owner uid (owner guard passes).
	 * @param array<string, mixed> $credData The existing credential's property bag.
	 * @param array<string, mixed> $params The request body params (e.g. `secret`).
	 * @param CredentialStore&\PHPUnit\Framework\MockObject\MockObject $store The vault mock.
	 * @param bool $saveFails Whether saving the metadata fails.
	 * @param string|null $storedUuid The stored credential's uuid, null for none.
	 *
	 * @return CredentialController The wired controller.
	 */
	private function makeUpdateController(
		string $ownerUid,
		array $credData,
		array $params,
		CredentialStore $store,
		bool $saveFails = false,
		?string $storedUuid = 'cred-1',
		bool $deleteFails = false,
		?\OCA\OpenRegister\Service\Credential\CredentialReferences $references = null,
		?\OCP\IL10N $l10n = null,
		?string $sessionUid = null,
	): CredentialController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($sessionUid ?? $ownerUid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$entity = new ObjectEntity();
		$entity->setOwner($ownerUid);
		$entity->setObject($credData);
		$entity->setUuid($storedUuid);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);
		$objectService->method('deleteObject')->willReturnCallback(
			function (ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false) use ($deleteFails): bool {
				if ($deleteFails === true) {
					throw new \RuntimeException('the object store is down');
				}

				$uuid = $deletion->uuid;
				$this->writtenUuids[] = $uuid;
				return true;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($saveFails) {
				$rest = [$options->extend, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy, $options->policy->silent, $options->policy->validation, $options->uploadedFiles, $options->actor->currentUser, $options->policy->failIfExists, $options->actor->unowned, $options->policy->dedupOverride, $options->actor->owner];
				$this->saves++;
				$this->writtenUuids[] = ($rest[3] ?? null);
				if ($saveFails === true) {
					throw new \RuntimeException('the object store is down');
				}

				$saved = new ObjectEntity();
				$saved->setObject($object);
				return $saved;
			}
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($params) {
				return array_key_exists($key, $params) ? $params[$key] : $default;
			}
		);

		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->errors[] = ['message' => $message, 'context' => $context];
			}
		);

		return CredentialControllerFactory::create(
			$request,
			$session,
			$this->createMock(IGroupManager::class),
			$objectService,
			$store,
			$this->createMock(ProviderCatalogue::class),
			$this->createMock(CredentialBrokerService::class),
			$this->createMock(CredentialAppTokenService::class),
			$this->createMock(OrganisationService::class),
			new SharePrincipalDeriver(),
			$logger,
			l10n: $l10n,
			references: $references
		);
	}//end makeUpdateController()

	/**
	 * A credential named by another identifier is written by the uuid of the row the guard checked.
	 */
	public function testAnUpdateWritesTheCheckedRowByItsUuid(): void {
		$puts = [];
		$store = $this->createMock(CredentialStore::class);
		$store->method('put')->willReturnCallback(
			function (string $uuid) use (&$puts): void {
				$puts[] = $uuid;
			}
		);

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'allowedApps' => ['hermiq']],
			params: ['secret' => 'gho_rotated'],
			store: $store,
			storedUuid: 'cred-uuid'
		);

		$this->assertSame(Http::STATUS_OK, $controller->update('cred-slug')->getStatus());
		$this->assertSame(['cred-uuid'], $puts);
		$this->assertSame(['cred-uuid'], $this->writtenUuids);
	}//end testAnUpdateWritesTheCheckedRowByItsUuid()

	/**
	 * A stored row that carries no uuid is refused: its writes would have nothing to name it by.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function writes(): array {
		return ['update' => ['update'], 'share update' => ['updateShares'], 'delete' => ['destroy']];
	}//end writes()

	#[DataProvider('writes')]
	public function testARowWithoutUuidIsRefused(string $method): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('put');
		$store->expects($this->never())->method('delete');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: ['secret' => 'gho_rotated', 'sharedWith' => [['type' => 'user', 'id' => 'bob']]],
			store: $store,
			storedUuid: null
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->{$method}('cred-1')->getStatus());
		$this->assertSame([], $this->writtenUuids);
	}//end testARowWithoutUuidIsRefused()

	/**
	 * A share update is written by the uuid of the row the guard checked.
	 */
	public function testAShareUpdateWritesTheCheckedRowByItsUuid(): void {
		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: ['sharedWith' => [['type' => 'user', 'id' => 'bob']]],
			store: $this->createMock(CredentialStore::class),
			storedUuid: 'cred-uuid'
		);

		$this->assertSame(Http::STATUS_OK, $controller->updateShares('cred-slug')->getStatus());
		$this->assertSame(['cred-uuid'], $this->writtenUuids);
	}//end testAShareUpdateWritesTheCheckedRowByItsUuid()

	/**
	 * The owner grants a share: the entry is stored on the credential and the
	 * answer carries the share list, never secret material.
	 */
	public function testTheOwnerGrantsAShareAndTheAnswerCarriesNoSecret(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn('gho_the_secret');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: ['sharedWith' => [['type' => 'user', 'id' => 'bob', 'permission' => 'use']]],
			store: $store,
			storedUuid: 'cred-uuid'
		);

		$response = $controller->updateShares('cred-uuid');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $this->saves);
		$this->assertSame([['type' => 'user', 'id' => 'bob', 'permission' => 'use']], $response->getData()['sharedWith']);
		$this->assertStringNotContainsString('gho_the_secret', json_encode($response->getData()));
	}//end testTheOwnerGrantsAShareAndTheAnswerCarriesNoSecret()

	/**
	 * A share recipient cannot re-share or widen the list: the owner-only guard
	 * refuses and nothing is written.
	 */
	public function testAShareRecipientCannotReShareOrWiden(): void {
		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github', 'sharedWith' => [['type' => 'user', 'id' => 'bob', 'permission' => 'use']]],
			params: ['sharedWith' => [['type' => 'user', 'id' => 'bob', 'permission' => 'use'], ['type' => 'user', 'id' => 'carol', 'permission' => 'use']]],
			store: $this->createMock(CredentialStore::class),
			storedUuid: 'cred-uuid',
			sessionUid: 'bob'
		);

		$response = $controller->updateShares('cred-uuid');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(0, $this->saves);
		$this->assertSame([], $this->writtenUuids);
	}//end testAShareRecipientCannotReShareOrWiden()

	/**
	 * A delete removes the checked row and its secret by the row's uuid.
	 */
	public function testADeleteRemovesTheCheckedRowByItsUuid(): void {
		$deleted = [];
		$store = $this->createMock(CredentialStore::class);
		$store->method('delete')->willReturnCallback(
			function (string $uuid) use (&$deleted): void {
				$deleted[] = $uuid;
			}
		);

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: [],
			store: $store,
			storedUuid: 'cred-uuid'
		);

		$this->assertSame(Http::STATUS_OK, $controller->destroy('cred-slug')->getStatus());
		$this->assertSame(['cred-uuid'], $this->writtenUuids);
		$this->assertSame(['cred-uuid'], $deleted);
	}//end testADeleteRemovesTheCheckedRowByItsUuid()

	/**
	 * The references finder over an app config where hermiq holds the credential id.
	 *
	 * @return \OCA\OpenRegister\Service\Credential\CredentialReferences
	 */
	private function referencedByHermiq(): \OCA\OpenRegister\Service\Credential\CredentialReferences {
		$config = $this->createMock(\OCP\IAppConfig::class);
		$config->method('getApps')->willReturn(['hermiq', 'files']);
		$config->method('getAllValues')->willReturnCallback(
			static fn (string $app): array => ($app === 'hermiq') ? ['llm.anthropicConfig' => '{"credentialId":"cred-uuid"}'] : ['enabled' => 'yes']
		);

		return new \OCA\OpenRegister\Service\Credential\CredentialReferences(
			$config,
			$this->createMock(\OCP\EventDispatcher\IEventDispatcher::class),
			new \Psr\Log\NullLogger()
		);
	}//end referencedByHermiq()

	/**
	 * A credential an app still points at is not deleted: 409 with the references, nothing removed (#2706).
	 */
	public function testAReferencedCredentialIsNotDeleted(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('delete');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'Claude', 'provider' => 'anthropic'],
			params: [],
			store: $store,
			storedUuid: 'cred-uuid',
			references: $this->referencedByHermiq()
		);

		$response = $controller->destroy('cred-slug');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame([['app' => 'hermiq', 'location' => 'config:llm.anthropicConfig', 'label' => '']], $response->getData()['references']);
		$this->assertSame([], $this->writtenUuids);
	}//end testAReferencedCredentialIsNotDeleted()

	/**
	 * force=true deletes a referenced credential anyway.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function testForceDeletesAReferencedCredential(): void {
		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'Claude', 'provider' => 'anthropic'],
			params: ['force' => 'true'],
			store: $this->createMock(CredentialStore::class),
			storedUuid: 'cred-uuid',
			references: $this->referencedByHermiq()
		);

		$this->assertSame(Http::STATUS_OK, $controller->destroy('cred-slug')->getStatus());
		$this->assertSame(['cred-uuid'], $this->writtenUuids);
	}//end testForceDeletesAReferencedCredential()

	/**
	 * The force flag counts as boolean true, 'true' or '1'; any other value keeps the 409.
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function forceSpellings(): array {
		return [
			'bool true' => [true, Http::STATUS_OK],
			'string one' => ['1', Http::STATUS_OK],
			'string false' => ['false', Http::STATUS_CONFLICT],
			'int one' => [1, Http::STATUS_CONFLICT],
		];
	}//end forceSpellings()

	/**
	 * Only the documented force spellings delete a referenced credential.
	 *
	 * @param mixed $force    The force parameter as sent.
	 * @param int   $expected The expected status.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('forceSpellings')]
	public function testOnlyTheDocumentedForceSpellingsDelete(mixed $force, int $expected): void {
		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'Claude', 'provider' => 'anthropic'],
			params: ['force' => $force],
			store: $this->createMock(CredentialStore::class),
			storedUuid: 'cred-uuid',
			references: $this->referencedByHermiq()
		);

		$this->assertSame($expected, $controller->destroy('cred-slug')->getStatus());
	}//end testOnlyTheDocumentedForceSpellingsDelete()

	/**
	 * A delete the object store refuses is a 500, and the secret stays in the vault.
	 */
	public function testAFailedDeleteKeepsTheSecret(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('delete');

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: [],
			store: $store,
			storedUuid: 'cred-uuid',
			deleteFails: true
		);

		$response = $controller->destroy('cred-slug');

		$this->assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['message' => 'Unable to delete credential']], [$response->getStatus(), $response->getData()]);
	}//end testAFailedDeleteKeepsTheSecret()

	/**
	 * A secret the store cannot remove after the object is deleted is a 500 that names the credential.
	 *
	 * @spec openspec/changes/credential-delete-secret-failure/specs/credential-broker/spec.md
	 */
	public function testASecretTheStoreCannotRemoveIsReported(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('delete')->willThrowException(new \RuntimeException('doriath unreachable'));

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: [],
			store: $store,
			storedUuid: 'cred-uuid'
		);

		$response = $controller->destroy('cred-slug');

		$this->assertSame(['cred-uuid'], $this->writtenUuids);
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame('cred-uuid', $response->getData()['id']);
		$this->assertStringContainsString('stored secret could not be removed', $response->getData()['message']);
		$this->assertStringNotContainsString('doriath', json_encode($response->getData()));
	}//end testASecretTheStoreCannotRemoveIsReported()

	/**
	 * A share update the object store refuses is a 500 without its cause.
	 */
	public function testAFailedShareUpdateIsAServerError(): void {
		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'My GitHub', 'provider' => 'github'],
			params: ['sharedWith' => [['type' => 'user', 'id' => 'bob']]],
			store: $this->createMock(CredentialStore::class),
			saveFails: true,
			storedUuid: 'cred-uuid'
		);

		$response = $controller->updateShares('cred-slug');

		$this->assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['message' => 'Unable to update shares']], [$response->getStatus(), $response->getData()]);
	}//end testAFailedShareUpdateIsAServerError()

	/**
	 * Only an administrator registers an app; nothing is minted for anyone else.
	 */
	public function testRegisterAppIsForAnAdministratorOnly(): void {
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->expects($this->never())->method('registerApp');

		$response = $this->makeAdminController(tokens: $tokens, admin: false)->registerApp(appId: 'dossiq');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testRegisterAppIsForAnAdministratorOnly()

	/**
	 * An app id longer than 32 characters is refused with 400 before anything is
	 * stored: its vault key would not fit the 64-character identifier column.
	 */
	public function testRegisterAppRefusesAnIdTooLongForTheVaultKey(): void {
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->expects($this->once())->method('registerApp')->with(str_repeat('a', 32))->willReturn('SECRET');

		$controller = $this->makeAdminController(tokens: $tokens);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->registerApp(appId: str_repeat('a', 33))->getStatus());
		$this->assertSame(Http::STATUS_CREATED, $controller->registerApp(appId: str_repeat('a', 32))->getStatus());
	}//end testRegisterAppRefusesAnIdTooLongForTheVaultKey()

	/**
	 * An app id with a trailing line ending is refused, so no secret is minted under that key.
	 *
	 * @return void
	 */
	public function testRegisterAppRefusesAnIdWithALineEnding(): void {
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->expects($this->never())->method('registerApp');

		$controller = $this->makeAdminController(tokens: $tokens);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->registerApp(appId: "dossiq\n")->getStatus());
	}//end testRegisterAppRefusesAnIdWithALineEnding()

	/**
	 * A controller whose session is an administrator.
	 *
	 * @param CredentialAppTokenService $tokens The app-token service.
	 *
	 * @return CredentialController The wired controller.
	 */
	private function makeAdminController(CredentialAppTokenService $tokens, bool $admin = true): CredentialController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return CredentialControllerFactory::create(
			$this->createMock(IRequest::class),
			$session,
			$groups,
			$this->createMock(ObjectService::class),
			$this->createMock(CredentialStore::class),
			$this->createMock(ProviderCatalogue::class),
			$this->createMock(CredentialBrokerService::class),
			$tokens,
			$this->createMock(OrganisationService::class),
			new SharePrincipalDeriver(),
			$this->createMock(\Psr\Log\LoggerInterface::class)
		);
	}//end makeAdminController()
	/**
	 * A nonce minted for app hermiq in this session, for the #2718 cases.
	 *
	 * @param bool $required Whether a call without a nonce is refused.
	 */
	private function hermiqNonce(bool $required): \OCA\OpenRegister\Service\Credential\BrokerSessionNonce {
		$config = $this->createMock(\OCP\IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$phpSession = $this->createMock(\OCP\ISession::class);
		$phpSession->method('getId')->willReturn('sess-1');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$appConfig = $this->createMock(\OCP\IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn($required);

		return new \OCA\OpenRegister\Service\Credential\BrokerSessionNonce(config: $config, session: $phpSession, userSession: $userSession, appConfig: $appConfig);
	}//end hermiqNonce()

	/**
	 * #2718: a nonce minted for the named app admits the call; one minted for another app refuses it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-nonce-minted-for-another-app-is-refused
	 */
	public function testSessionBrokerNonceBindsTheBootedApp(): void {
		$nonces = $this->hermiqNonce(required: true);
		$good = (string)$nonces->mint(appId: 'hermiq');
		$other = (string)$nonces->mint(appId: 'dossiq');
		$cred = ['provider' => 'github', 'allowedApps' => ['hermiq']];
		$base = ['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister'];

		$admitted = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $base + ['appNonce' => $good], $nonces);
		$this->assertSame(Http::STATUS_OK, $admitted->sessionBrokerRequest('cred-1')->getStatus());

		$this->clientOptions = null;
		$refused = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $base + ['appNonce' => $other], $nonces);
		$this->assertSame(Http::STATUS_FORBIDDEN, $refused->sessionBrokerRequest('cred-1')->getStatus());
		$this->assertNull($this->clientOptions, 'a nonce minted for another app makes no upstream request');

		$missing = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $base, $nonces);
		$this->assertSame(Http::STATUS_FORBIDDEN, $missing->sessionBrokerRequest('cred-1')->getStatus());
	}//end testSessionBrokerNonceBindsTheBootedApp()

	/**
	 * #17231: a session call whose nonce was minted for another app is refused and the refusal is logged.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-nonce-minted-for-another-app-is-refused
	 */
	public function testSessionBrokerNonceRefusalIsAudited(): void {
		$nonces = $this->hermiqNonce(required: true);
		$other = (string)$nonces->mint(appId: 'dossiq');
		$cred = ['provider' => 'github', 'allowedApps' => ['hermiq']];
		$params = ['id' => 'cred-1', 'appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister', 'appNonce' => $other];

		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('session request refused'),
			$this->callback(static fn (array $context): bool => $context['credential'] === 'cred-1'
				&& $context['app'] === 'hermiq'
				&& $context['user'] === 'alice'
				&& in_array($other, $context, true) === false)
		);

		$controller = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $params, $nonces, $logger);
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->sessionBrokerRequest('cred-1')->getStatus());
	}//end testSessionBrokerNonceRefusalIsAudited()

	/**
	 * #17231: a session call without a nonce, while one is required, is refused and the refusal is logged.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-nonce-minted-for-another-app-is-refused
	 */
	public function testSessionBrokerMissingNonceRefusalIsAudited(): void {
		$nonces = $this->hermiqNonce(required: true);
		$cred = ['provider' => 'github', 'allowedApps' => ['hermiq']];
		$params = ['id' => 'cred-1', 'appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister'];

		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('session request refused'),
			$this->callback(static fn (array $context): bool => $context['credential'] === 'cred-1'
				&& $context['app'] === 'hermiq'
				&& $context['user'] === 'alice')
		);

		$controller = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $params, $nonces, $logger);
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->sessionBrokerRequest('cred-1')->getStatus());
	}//end testSessionBrokerMissingNonceRefusalIsAudited()

	/**
	 * #2718: while the nonce is not required, a call without one keeps working; a wrong one is still refused.
	 */
	public function testSessionBrokerWithoutNonceAdmittedUntilRequired(): void {
		$nonces = $this->hermiqNonce(required: false);
		$cred = ['provider' => 'github', 'allowedApps' => ['hermiq']];
		$base = ['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister'];

		$missing = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $base, $nonces);
		$this->assertSame(Http::STATUS_OK, $missing->sessionBrokerRequest('cred-1')->getStatus());

		$wrong = $this->makeController('alice', 'alice', $cred, $this->githubProvider(), 'SECRET123', false, $base + ['appNonce' => 'forged'], $nonces);
		$this->assertSame(Http::STATUS_FORBIDDEN, $wrong->sessionBrokerRequest('cred-1')->getStatus());
	}//end testSessionBrokerWithoutNonceAdmittedUntilRequired()

	/**
	 * Headers that are not a name => value map are dropped, never forwarded.
	 */
	public function testHeadersThatAreNotAMapAreNotForwarded(): void {
		$params = ['appId' => 'hermiq', 'method' => 'GET', 'path' => '/repos/Conduction/openregister'];

		$mapped = $this->makeController('alice', 'alice', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->githubProvider(), 'SECRET123', false, $params + ['headers' => ['X-Trace' => 'abc']]);
		$this->assertSame(Http::STATUS_OK, $mapped->sessionBrokerRequest('cred-1')->getStatus());
		$this->assertSame('abc', $this->clientOptions['headers']['X-Trace']);

		$raw = $this->makeController('alice', 'alice', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->githubProvider(), 'SECRET123', false, $params + ['headers' => 'X-Trace: abc']);
		$this->assertSame(Http::STATUS_OK, $raw->sessionBrokerRequest('cred-1')->getStatus());
		$this->assertSame(['Authorization'], array_keys($this->clientOptions['headers']));
	}//end testHeadersThatAreNotAMapAreNotForwarded()

	/**
	 * A credential no app points at is deleted without force.
	 */
	public function testAnUnreferencedCredentialIsDeleted(): void {
		$config = $this->createMock(\OCP\IAppConfig::class);
		$config->method('getApps')->willReturn(['files']);
		$config->method('getAllValues')->willReturn(['enabled' => 'yes']);
		$references = new \OCA\OpenRegister\Service\Credential\CredentialReferences(
			$config,
			$this->createMock(\OCP\EventDispatcher\IEventDispatcher::class),
			new \Psr\Log\NullLogger()
		);

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'Claude', 'provider' => 'anthropic'],
			params: [],
			store: $this->createMock(CredentialStore::class),
			storedUuid: 'cred-uuid',
			references: $references
		);

		$this->assertSame(Http::STATUS_OK, $controller->destroy('cred-slug')->getStatus());
		$this->assertSame(['cred-uuid'], $this->writtenUuids);
	}//end testAnUnreferencedCredentialIsDeleted()

	/**
	 * The still-in-use refusal speaks the caller's language.
	 */
	public function testTheStillInUseRefusalIsTranslated(): void {
		$l10n = $this->createMock(\OCP\IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: '.$text);

		$controller = $this->makeUpdateController(
			ownerUid: 'alice',
			credData: ['name' => 'Claude', 'provider' => 'anthropic'],
			params: [],
			store: $this->createMock(CredentialStore::class),
			storedUuid: 'cred-uuid',
			references: $this->referencedByHermiq(),
			l10n: $l10n
		);

		$response = $controller->destroy('cred-slug');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertStringStartsWith('NL: This credential is still in use.', $response->getData()['message']);
	}//end testTheStillInUseRefusalIsTranslated()

	/**
	 * A caller whose session ends between the two reads gets no groups, and the group manager is not asked.
	 */
	public function testSharedWithMeWithoutASessionUserAsksNoGroups(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('getUserGroupIds');

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('findAll')->willReturn([]);

		$controller = CredentialControllerFactory::create(
			$this->createMock(IRequest::class),
			$session,
			$groups,
			$objectService,
			$this->createMock(CredentialStore::class),
			$this->createMock(ProviderCatalogue::class),
			$this->createMock(CredentialBrokerService::class),
			$this->createMock(CredentialAppTokenService::class),
			$this->createMock(OrganisationService::class),
			new SharePrincipalDeriver(),
			$this->createMock(LoggerInterface::class)
		);

		$response = $controller->sharedWithMe();

		$this->assertSame([Http::STATUS_OK, ['results' => [], 'total' => 0]], [$response->getStatus(), $response->getData()]);
	}//end testSharedWithMeWithoutASessionUserAsksNoGroups()
}//end class
