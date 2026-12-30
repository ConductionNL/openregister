<?php

/**
 * CredentialBrokerClientCredentialsTest — the broker's client-credentials kind (openregister#2720).
 *
 * A `client-credentials` catalogue entry stores an OAuth2 client secret; the broker
 * exchanges it, with the credential's client id, for an access token and injects only
 * that token through the entry's own authScheme. Every guard still runs before the token
 * endpoint is contacted, the client secret never reaches an app, and a cached token the
 * provider refuses is replaced once.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\ClientCredentialsExchange;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
class CredentialBrokerClientCredentialsTest extends TestCase {
	/** @var array<int, array{method: string, url: string, options: array<string, mixed>}> Every proxied call. */
	private array $calls = [];

	/** @var array<int, int> The statuses the provider answers with, in order (the last repeats). */
	private array $statuses = [200];

	/** @var array<int, array<string, mixed>> Every accessToken() call on the exchange. */
	private array $exchanges = [];

	/** @var bool Whether the exchange claims its token came from the cache. */
	private bool $cachedToken = false;

	protected function setUp(): void {
		$this->calls       = [];
		$this->statuses    = [200];
		$this->exchanges   = [];
		$this->cachedToken = false;
	}

	public function testTheExchangedTokenIsInjectedThroughTheAuthScheme(): void {
		$broker = $this->makeBroker(credData: $this->credential());

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');

		$this->assertSame(200, $answer['status']);
		$this->assertSame('Bearer EXCHANGED-TOKEN', $this->calls[0]['options']['headers']['Authorization']);
		$this->assertSame('https://brp.example.nl/haalcentraal/api/brp/personen', $this->calls[0]['url']);
		$this->assertCount(1, $this->exchanges);
		$this->assertSame('client-abc', $this->exchanges[0]['clientId']);
		$this->assertSame('CLIENT-SECRET', $this->exchanges[0]['clientSecret']);
		$this->assertFalse($this->exchanges[0]['fresh']);
		$this->assertStringNotContainsString('CLIENT-SECRET', (string)json_encode($this->calls));
	}

	public function testAGuardRefusalHappensBeforeTheTokenEndpointIsContacted(): void {
		$broker = $this->makeBroker(credData: $this->credential(allowedApps: ['pipelinq']));

		try {
			$broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');
			$this->fail('an app the credential does not allow must be refused');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame([], $this->exchanges);
			$this->assertSame([], $this->calls);
		}
	}

	public function testAPathOutsideTheAllowRulesIsRefusedBeforeTheExchange(): void {
		$broker = $this->makeBroker(credData: $this->credential());

		try {
			$broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'DELETE', path: '/haalcentraal/api/brp/personen');
			$this->fail('a method outside the allow-rules must be refused');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame([], $this->exchanges);
		}
	}

	public function testACredentialWithoutAClientIdIsRefused(): void {
		$data = $this->credential();
		unset($data['clientId']);
		$broker = $this->makeBroker(credData: $data);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');
	}

	public function testWithoutTheExchangeServiceTheKindFailsClosed(): void {
		$broker = $this->makeBroker(credData: $this->credential(), withExchange: false);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-cached-token-the-provider-refuses-is-replaced-once
	 */
	public function testACachedTokenTheProviderRefusesIsReplacedOnce(): void {
		$this->cachedToken = true;
		$this->statuses    = [401, 200];
		$broker = $this->makeBroker(credData: $this->credential());

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');

		$this->assertSame(200, $answer['status']);
		$this->assertCount(2, $this->calls);
		$this->assertSame([false, true], array_column($this->exchanges, 'fresh'));
		$this->assertSame('Bearer FRESH-TOKEN', $this->calls[1]['options']['headers']['Authorization']);
	}

	public function testAFreshTokenTheProviderRefusesGoesBackAsItIs(): void {
		$this->statuses = [401];
		$broker = $this->makeBroker(credData: $this->credential());

		$answer = $broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');

		$this->assertSame(401, $answer['status']);
		$this->assertCount(1, $this->calls);
		$this->assertCount(1, $this->exchanges);
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
	 */
	public function testTheClientSecretIsNeverResolvedAppSide(): void {
		$broker = $this->makeBroker(credData: $this->credential());

		$this->assertNull($broker->resolveInjectable(credentialId: 'cred-1', appId: 'dossiq'));
		$this->assertSame([], $this->exchanges);
	}

	public function testAnOutsideVaultCannotHoldAClientCredentialsSecret(): void {
		$data = $this->credential() + ['custody' => 'outside', 'vaultRef' => 'kv/brp#secret'];
		$broker = $this->makeBroker(credData: $data);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'dossiq', method: 'GET', path: '/haalcentraal/api/brp/personen');
	}

	/**
	 * A client-credentials credential's object.
	 *
	 * @param array<int, string> $allowedApps The apps it allows.
	 *
	 * @return array<string, mixed> The property bag.
	 */
	private function credential(array $allowedApps = ['dossiq']): array {
		return [
			'provider' => 'brp-gateway',
			'owner' => 'alice',
			'allowedApps' => $allowedApps,
			'clientId' => 'client-abc',
		];
	}

	/**
	 * Wire a broker with mocked collaborators and a recording exchange.
	 *
	 * @param array<string, mixed> $credData     The credential object's property bag.
	 * @param bool                 $withExchange Whether the exchange collaborator is present.
	 *
	 * @return CredentialBrokerService The broker under test.
	 */
	private function makeBroker(array $credData, bool $withExchange = true): CredentialBrokerService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$entity = new ObjectEntity();
		$entity->setOwner('alice');
		$entity->setObject($credData);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn(
			[
				'identifier' => 'brp-gateway',
				'kind' => 'client-credentials',
				'baseUrl' => 'https://brp.example.nl',
				'tokenExchange' => ['grantType' => 'client_credentials', 'tokenEndpoint' => 'https://auth.example.nl/token'],
				'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
				'allowRules' => [['method' => 'GET', 'pathPattern' => '/haalcentraal/api/brp/*']],
			]
		);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn('CLIENT-SECRET');

		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $url, array $options): IResponse {
				$status = ($this->statuses[count($this->calls)] ?? end($this->statuses));
				$this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($status);
				$response->method('getHeaders')->willReturn([]);
				$response->method('getBody')->willReturn('{}');
				return $response;
			}
		);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$exchange = null;
		if ($withExchange === true) {
			$exchange = $this->createMock(ClientCredentialsExchange::class);
			$exchange->method('accessToken')->willReturnCallback(
				function (array $exchange, string $credentialId, string $clientId, string $clientSecret): array {
					$this->exchanges[] = ['clientId' => $clientId, 'clientSecret' => $clientSecret, 'fresh' => false];
					return ['token' => 'EXCHANGED-TOKEN', 'cached' => $this->cachedToken];
				}
			);
			$exchange->method('freshAccessToken')->willReturnCallback(
				function (array $exchange, string $credentialId, string $clientId, string $clientSecret): array {
					$this->exchanges[] = ['clientId' => $clientId, 'clientSecret' => $clientSecret, 'fresh' => true];
					return ['token' => 'FRESH-TOKEN', 'cached' => false];
				}
			);
		}

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class),
				groupManager: null,
				userManager: null,
				objectGrants: null
			),
			outbound: new CredentialOutbound(
				clientService: $clientService,
				logger: $this->createMock(LoggerInterface::class),
				tokens: new CredentialTokenSources(
					oauth2: new OAuth2TokenExchanges(clientCredentials: $exchange)
				)
			)
		);
	}
}
