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
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Credential\CredentialBrokerService
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions
 * @uses \OCA\OpenRegister\Service\CauseFrame
 * @uses \OCA\OpenRegister\Service\Credential\BrokerCallRun
 * @uses \OCA\OpenRegister\Service\Credential\CredentialOutbound
 * @uses \OCA\OpenRegister\Service\Credential\CredentialPrincipals
 * @uses \OCA\OpenRegister\Service\Credential\CredentialSources
 * @uses \OCA\OpenRegister\Service\Credential\InjectableSecretRequest
 * @uses \OCA\OpenRegister\Service\Credential\OutsideCustody
 * @uses \OCA\OpenRegister\Contract\ObjectFindOptions
 */
class CredentialBrokerGuardEdgesTest extends TestCase {
	/** @var array<int, string> Every warning the broker logged. */
	private array $warnings = [];

	/** @var array<int, array{method: string, url: string, options: array<string, mixed>}> Every proxied call. */
	private array $calls = [];

	/** @var array<int, array<string, string>> Every client-credentials exchange. */
	private array $exchanges = [];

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
	private function broker(array $provider, ?string $stored = 'STORED-SECRET', array $credData = [], mixed $body = '{}', ?CredentialStore $store = null): CredentialBrokerService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$entity = new ObjectEntity();
		$entity->setOwner('alice');
		$entity->setObject(['provider' => 'api', 'owner' => 'alice', 'allowedApps' => ['dossiq']] + $credData);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);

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
				organisationService: $this->createMock(OrganisationService::class),
				groupManager: null,
				userManager: null
			),
			outbound: new CredentialOutbound(clientService: $clientService, logger: $logger, clientCredentials: $exchange),
			objectGrants: null
		);
	}
}
