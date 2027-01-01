<?php

/**
 * CredentialBrokerGuardEdgesTest — the broker's less-travelled refusals and pass-throughs.
 *
 * Each case drives the public request() / resolveInjectableFields() surface and asserts both the
 * outcome and the logged refusal reason, so a guard that stops firing (or fires for the wrong
 * reason) fails here.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\ClientCredentialsExchange;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialFieldReader;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCP\IGroupManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerCallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\ShareGrantee::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\ShareListCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWrites::class)]
class CredentialBrokerGuardEdgesTest extends TestCase {
	/** @var array<int, string> Every warning the broker logged. */
	private array $warnings = [];

	/** @var array<int, array{method: string, url: string, options: array<string, mixed>}> Every proxied call. */
	private array $calls = [];

	/** @var array<int, array<string, string>> Every client-credentials exchange. */
	private array $exchanges = [];

	/** @var ObjectService The object service the last broker was wired with. */
	private $objects;

	/** @var OrganisationService The organisation service the last broker was wired with. */
	private $organisations;

	protected function setUp(): void {
		$this->warnings  = [];
		$this->calls     = [];
		$this->exchanges = [];
	}

	public function testAnEmptyPathIsRefusedBeforeTheCredentialIsLoaded(): void {
		$broker = $this->broker(provider: $this->secretProvider());

		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: ''), 'path must be a single-slash-rooted relative path');
		$this->assertSame([], $this->calls);
	}

	public function testANonArrayAllowRuleIsSkippedAndALaterRuleStillMatches(): void {
		$provider = $this->secretProvider();
		$provider['allowRules'] = ['GET /api/*', null, ['method' => 'GET', 'pathPattern' => '/api/*']];
		$broker = $this->broker(provider: $provider);

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'get', path: '/api/items');

		$this->assertSame(200, $answer['status']);
		$this->assertSame('https://api.example.nl/api/items', $this->calls[0]['url']);
		$this->assertSame('Bearer STORED-SECRET', $this->calls[0]['options']['headers']['Authorization']);

		// A non-array rule admits nothing on its own.
		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'DELETE', path: '/api/items'), 'no allow-rule matches DELETE /api/items');
		$this->assertCount(1, $this->calls);
	}

	public function testAnUnsupportedBaseUrlSourceIsRefused(): void {
		$provider = $this->secretProvider();
		$provider['baseUrlFrom'] = 'credentialField';
		$broker = $this->broker(provider: $provider);

		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items'), 'unsupported baseUrlFrom "credentialField"');
		$this->assertSame([], $this->calls);
	}

	public function testABaseUrlWithoutAHostViolatesTheHostLock(): void {
		$provider = $this->secretProvider();
		$provider['baseUrl'] = 'api-without-scheme';
		$broker = $this->broker(provider: $provider);

		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items'), 'host-lock violation for provider host ""');
		$this->assertSame([], $this->calls);
	}

	public function testAStreamedResponseBodyIsReadIntoAString(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, '{"streamed":true}');
		rewind($stream);
		$broker = $this->broker(provider: $this->secretProvider(), body: $stream);

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items');

		$this->assertSame('{"streamed":true}', $answer['body']);
	}

	public function testASecretCredentialWithNothingStoredIsRefused(): void {
		$broker = $this->broker(provider: $this->secretProvider(), stored: null);

		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items'), 'no secret stored for credential');
		$this->assertSame([], $this->calls);
	}

	public function testAClientCredentialsCredentialWithAnEmptyClientSecretIsRefused(): void {
		$broker = $this->broker(provider: $this->clientCredentialsProvider(), stored: '', credData: ['clientId' => 'client-abc']);

		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items'), 'no client secret stored for credential');
		$this->assertSame([], $this->exchanges);
	}

	public function testAMissingClientIdIsReadFromTheStoredLoginField(): void {
		$store = $this->createMockForIntersectionOfInterfaces([CredentialStore::class, CredentialFieldReader::class]);
		$store->method('get')->willReturn('CLIENT-SECRET');
		$store->expects($this->once())->method('getFields')->with('cred-1', 'personal')
			->willReturn([CredentialFieldReader::FIELD_LOGIN => ['value' => '  client-from-field  ', 'secret' => false]]);
		$broker = $this->broker(provider: $this->clientCredentialsProvider(), store: $store);

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items');

		$this->assertSame(200, $answer['status']);
		$this->assertSame([['clientId' => 'client-from-field', 'clientSecret' => 'CLIENT-SECRET']], $this->exchanges);
		$this->assertSame('Bearer EXCHANGED', $this->calls[0]['options']['headers']['Authorization']);
	}

	public function testFieldsOfACustodyKindAreNeverResolvedFromASingleValueStore(): void {
		$broker = $this->broker(provider: $this->clientCredentialsProvider(), credData: ['clientId' => 'client-abc']);

		$this->assertNull($broker->resolveInjectableFields(new InjectableSecretRequest(credentialId: 'cred-1', appId: 'dossiq')));
		$this->assertSame(['[CredentialBroker] resolveInjectable refused for the client-credentials kind: cred-1'], $this->warnings);
	}

	public function testFieldsOfAnOutsideVaultConnectionAreRefused(): void {
		$store = $this->createMockForIntersectionOfInterfaces([CredentialStore::class, CredentialFieldReader::class]);
		$store->expects($this->never())->method('getFields');
		$provider = ['identifier' => 'vault', 'kind' => 'outside-vault'];
		$broker = $this->broker(provider: $provider, store: $store);

		$this->assertDenied(
			fn () => $broker->resolveInjectableFields(new InjectableSecretRequest(credentialId: 'cred-1', appId: 'dossiq')),
			'an outside-vault connection is never resolved app-side'
		);
	}

	public function testFieldsOfAnInjectOnlyCredentialWithNoFieldsStoredAreRefused(): void {
		$this->assertInjectOnlyFieldsDenied(read: []);
	}

	public function testFieldsOfAnInjectOnlyCredentialTheStoreCannotReadAreRefused(): void {
		$this->assertInjectOnlyFieldsDenied(read: null);
	}

	public function testAnOrganisationCredentialWithoutAnOrganisationIsRefused(): void {
		$broker = $this->broker(provider: $this->secretProvider(), credData: ['scope' => 'organisation']);

		$this->assertDenied(fn () => $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items'), 'organisation credential has no organisation');
		$this->assertSame([], $this->calls);
	}

	public function testAGrantResolverIsNotAskedAboutACredentialWithoutAnId(): void {
		$grants = $this->createMock(ObjectGrantResolver::class);
		$grants->expects($this->never())->method('grantCarriesVerb');
		$broker = $this->broker(provider: $this->secretProvider(), grants: $grants);

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items');

		// Admitted by the personal owner guard instead.
		$this->assertSame(200, $answer['status']);
	}

	public function testASessionUserOutsideTheCredentialsOrganisationGetsNoGrant(): void {
		$grants = $this->createMock(ObjectGrantResolver::class);
		$grants->expects($this->never())->method('grantCarriesVerb');
		$broker = $this->broker(provider: $this->secretProvider(), credData: ['organisation' => 'org-x'], grants: $grants, uuid: 'cred-uuid');
		$this->organisations->expects($this->once())->method('hasAccessToOrganisation')->with('org-x')->willReturn(false);

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items');

		$this->assertSame(200, $answer['status']);
	}

	public function testASessionlessCallerAssertingNoOrganisationGetsNoGrant(): void {
		$grants = $this->createMock(ObjectGrantResolver::class);
		$grants->expects($this->never())->method('grantCarriesVerb');
		$broker = $this->broker(provider: $this->secretProvider(), credData: ['owner' => 'bob', 'organisation' => 'org-x'], grants: $grants, withSession: false, uuid: 'cred-uuid');
		$this->organisations->expects($this->never())->method('hasAccessToOrganisation');

		// request() never asserts an acting organisation; bob is admitted as the owner instead.
		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items', actingUserId: 'bob');

		$this->assertSame(200, $answer['status']);
	}

	public function testAnUnresolvableSessionlessUserHasNoGroups(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('getUserGroupIds');
		$broker = $this->broker(
			provider: $this->secretProvider(),
			credData: ['owner' => 'bob', 'sharedWith' => [['type' => 'group', 'id' => 'staff', 'permission' => 'use']]],
			groups: $groups,
			withSession: false
		);

		// The group share admits nobody; bob is admitted as the owner instead.
		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/api/items', actingUserId: 'bob');

		$this->assertSame(200, $answer['status']);
	}

	public function testAnOutsideCredentialCannotBeMintedWithoutOutsideCustody(): void {
		$broker = $this->broker(provider: $this->secretProvider());
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Outside vault credentials are not available on this instance');
		$broker->mintCredential(
			mint: new CredentialMint(name: 'Vaulted', provider: 'api', owner: 'alice', metadata: ['custody' => 'outside', 'vaultRef' => 'kv/api#token']),
			options: new CredentialMintOptions(secret: '')
		);
	}

	/**
	 * An inject-only credential whose field store reads `$read` is refused, naming that nothing is stored.
	 *
	 * @param array<string, mixed>|null $read What the store's getFields() answers.
	 *
	 * @return void
	 */
	private function assertInjectOnlyFieldsDenied(?array $read): void {
		$store = $this->createMockForIntersectionOfInterfaces([CredentialStore::class, CredentialFieldReader::class]);
		$store->method('getFields')->willReturn($read);
		$broker = $this->broker(provider: ($this->secretProvider() + ['inject_only' => true]), store: $store);

		$this->assertDenied(
			fn () => $broker->resolveInjectableFields(new InjectableSecretRequest(credentialId: 'cred-1', appId: 'dossiq')),
			'no secret stored for inject-only credential'
		);
	}

	/**
	 * Run the call and assert it was refused with exactly this logged reason.
	 *
	 * @param callable $call   The call.
	 * @param string   $reason The refusal reason the broker must log.
	 *
	 * @return void
	 */
	private function assertDenied(callable $call, string $reason): void {
		try {
			$call();
			$this->fail('expected a refusal: ' . $reason);
		} catch (CredentialAccessDeniedException $e) {
			$this->assertSame('Request not permitted', $e->getMessage());
			$this->assertSame(['[CredentialBrokerService] request denied: ' . $reason], $this->warnings);
		}
	}

	/**
	 * @return array<string, mixed> A plain secret-kind provider.
	 */
	private function secretProvider(): array {
		return [
			'identifier' => 'api',
			'baseUrl' => 'https://api.example.nl',
			'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
			'allowRules' => [['method' => 'GET', 'pathPattern' => '/api/*']],
		];
	}

	/**
	 * @return array<string, mixed> A client-credentials provider.
	 */
	private function clientCredentialsProvider(): array {
		return [
			'identifier' => 'api',
			'kind' => 'client-credentials',
			'baseUrl' => 'https://api.example.nl',
			'tokenExchange' => ['grantType' => 'client_credentials', 'tokenEndpoint' => 'https://auth.example.nl/token'],
			'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
			'allowRules' => [['method' => 'GET', 'pathPattern' => '/api/*']],
		];
	}

	/**
	 * Wire a broker for alice's personal credential.
	 *
	 * @param array<string, mixed>  $provider The catalogue entry.
	 * @param string|null           $stored   The single stored value (when no store is given).
	 * @param array<string, mixed>  $credData Extra credential properties.
	 * @param mixed                 $body     The upstream response body.
	 * @param CredentialStore|null  $store    A store to use instead of the single-value one.
	 *
	 * @return CredentialBrokerService
	 */
	private function broker(
		array $provider,
		?string $stored = 'STORED-SECRET',
		array $credData = [],
		mixed $body = '{}',
		?CredentialStore $store = null,
		?ObjectGrantResolver $grants = null,
		?IGroupManager $groups = null,
		bool $withSession = true,
		?string $uuid = null,
	): CredentialBrokerService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($withSession === true ? $user : null);

		$data   = array_merge(['provider' => 'api', 'owner' => 'alice', 'allowedApps' => ['dossiq']], $credData);
		$entity = new ObjectEntity();
		if ($uuid !== null) {
			$entity->setUuid($uuid);
		}

		$entity->setOwner($data['owner']);
		$entity->setObject($data);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);
		$this->objects = $objectService;
		$this->organisations = $this->createMock(OrganisationService::class);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);

		if ($store === null) {
			$store = $this->createMock(CredentialStore::class);
			$store->method('get')->willReturn($stored);
		}

		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $url, array $options) use ($body): IResponse {
				$this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn(200);
				$response->method('getHeaders')->willReturn([]);
				$response->method('getBody')->willReturn($body);
				return $response;
			}
		);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		$exchange = $this->createMock(ClientCredentialsExchange::class);
		$exchange->method('accessToken')->willReturnCallback(
			function (array $exchange, string $credentialId, string $clientId, string $clientSecret): array {
				$this->exchanges[] = ['clientId' => $clientId, 'clientSecret' => $clientSecret];
				return ['token' => 'EXCHANGED', 'cached' => false];
			}
		);

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $this->organisations,
				groupManager: $groups,
				userManager: null,
				objectGrants: $grants
			),
			outbound: new CredentialOutbound(clientService: $clientService, logger: $logger, tokens: new CredentialTokenSources(oauth2: new OAuth2TokenExchanges(clientCredentials: $exchange)))
		);
	}
}
