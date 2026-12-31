<?php

/**
 * CredentialBrokerOAuth2Test — the broker's kind-aware injection and host resolution.
 *
 * The regression this file exists for is the one that would be silent: an existing
 * credential whose catalogue entry declares no `kind` must take the OLD path, byte
 * for byte, and must never touch the refresh service. Everything else here is a
 * fail-closed property: the object's mirrored `kind` never decides the injection
 * path, an entry with no `oauth2` block cannot serve one, a per-credential host is
 * resolved from the credential and refused when unsafe, and every guard still runs
 * BEFORE anything reaches a token endpoint.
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-injection-is-selected-by-kind
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshService;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget;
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
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceHost::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2RefreshTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\TokenSetAddress::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceOrigin::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenSetAccess::class)]
class CredentialBrokerOAuth2Test extends TestCase {
	/** @var array<string, mixed>|null The options the outbound client was called with. */
	private ?array $capturedOptions = null;

	/** @var string|null The URL the outbound client was called with. */
	private ?string $capturedUrl = null;

	/** @var integer How many times the refresh service was asked for an access token. */
	private int $refreshCalls = 0;

	/** @var OAuth2RefreshTarget|null The target the refresh service was last asked to refresh. */
	private ?OAuth2RefreshTarget $refreshTarget = null;

	protected function setUp(): void {
		$this->capturedOptions = null;
		$this->capturedUrl = null;
		$this->refreshCalls = 0;
		$this->refreshTarget = null;
	}

	public function testAnEntryWithNoKindTakesTheUnchangedSecretPath(): void {
		$broker = $this->makeBroker(
			credData: ['provider' => 'github', 'owner' => 'alice', 'allowedApps' => ['hermiq']],
			provider: [
				'identifier' => 'github',
				'baseUrl' => 'https://api.github.com',
				'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'],
				'allowRules' => [['method' => 'GET', 'pathPattern' => '/user']],
			],
			secret: 'CLASSIC_SECRET_VALUE'
		);

		$broker->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user');

		$this->assertSame('token CLASSIC_SECRET_VALUE', $this->capturedOptions['headers']['Authorization']);
		$this->assertSame(0, $this->refreshCalls, 'a classic credential must never reach the refresh service');
	}

	public function testAnOAuth2EntryInjectsTheRefreshedAccessToken(): void {
		$broker = $this->makeBroker(
			credData: [
				'provider' => 'x',
				'owner' => 'alice',
				'allowedApps' => ['pipelinq'],
				'kind' => 'oauth2-token-set',
				'status' => 'active',
			],
			provider: $this->oauth2Provider(),
			secret: null
		);

		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'GET', path: '/2/users/me');

		$this->assertSame('Bearer LIVE_ACCESS_TOKEN', $this->capturedOptions['headers']['Authorization']);
		$this->assertSame(1, $this->refreshCalls);
	}

	public function testTheCatalogueWinsOverAStaleKindOnTheObject(): void {
		$broker = $this->makeBroker(
			// The object claims the classic kind; the catalogue says otherwise. If the
			// object could decide, its owner could change what their credential does
			// with an ordinary object write.
			credData: [
				'provider' => 'x',
				'owner' => 'alice',
				'allowedApps' => ['pipelinq'],
				'kind' => 'secret',
				'status' => 'active',
			],
			provider: $this->oauth2Provider(),
			secret: 'SHOULD_NOT_BE_USED'
		);

		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'GET', path: '/2/users/me');

		$this->assertSame('Bearer LIVE_ACCESS_TOKEN', $this->capturedOptions['headers']['Authorization']);
	}

	public function testATokenEndpointSuppliedByTheCallerOrTheObjectIsIgnored(): void {
		$broker = $this->makeBroker(
			credData: [
				'provider' => 'x',
				'owner' => 'alice',
				'allowedApps' => ['pipelinq'],
				'kind' => 'oauth2-token-set',
				'status' => 'active',
				'oauth2' => ['tokenEndpoint' => 'https://evil.example/token'],
			],
			provider: $this->oauth2Provider(),
			secret: null
		);

		$broker->request(
			credentialId: 'cred-1',
			appId: 'pipelinq',
			method: 'GET',
			path: '/2/users/me',
			headers: ['X-Token-Endpoint' => 'https://evil.example/token'],
			body: '{"tokenEndpoint":"https://evil.example/token"}'
		);

		$this->assertSame(1, $this->refreshCalls);
		$this->assertSame('https://api.x.com/2/oauth2/token', $this->refreshTarget->provider['oauth2']['tokenEndpoint']);
		$this->assertStringStartsWith('https://api.x.com/', (string)$this->capturedUrl);
	}

	public function testAnOAuth2EntryWithNoOauth2BlockIsDenied(): void {
		$provider = $this->oauth2Provider();
		unset($provider['oauth2']);

		$broker = $this->makeBroker(
			credData: ['provider' => 'x', 'owner' => 'alice', 'allowedApps' => ['pipelinq'], 'kind' => 'oauth2-token-set'],
			provider: $provider,
			secret: null
		);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'GET', path: '/2/users/me');
	}

	public function testWithoutTheRefreshServiceAnOAuth2CredentialFailsClosed(): void {
		$broker = $this->makeBroker(
			credData: ['provider' => 'x', 'owner' => 'alice', 'allowedApps' => ['pipelinq'], 'kind' => 'oauth2-token-set'],
			provider: $this->oauth2Provider(),
			secret: 'A_TOKEN_SET_DOCUMENT',
			withRefreshService: false
		);

		// Falling through to the classic branch would put a whole JSON document in an
		// Authorization header and read the provider's refusal as a credential fault.
		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'GET', path: '/2/users/me');
	}

	public function testAPerAccountHostIsResolvedFromTheCredential(): void {
		$broker = $this->makeBroker(
			credData: [
				'provider' => 'mastodon',
				'owner' => 'alice',
				'allowedApps' => ['pipelinq'],
				'kind' => 'oauth2-token-set',
				'status' => 'active',
				'instanceBaseUrl' => 'https://mastodon.example',
			],
			provider: [
				'identifier' => 'mastodon',
				'kind' => 'oauth2-token-set',
				'baseUrlFrom' => 'instanceBaseUrl',
				'oauth2' => ['tokenEndpoint' => '/oauth/token'],
				'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
				'allowRules' => [['method' => 'POST', 'pathPattern' => '/api/v1/statuses']],
			],
			secret: null
		);

		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'POST', path: '/api/v1/statuses');

		$this->assertSame('https://mastodon.example/api/v1/statuses', $this->capturedUrl);
	}

	public function testAPerAccountCredentialWithAnUnsafeHostIsDenied(): void {
		$broker = $this->makeBroker(
			credData: [
				'provider' => 'mastodon',
				'owner' => 'alice',
				'allowedApps' => ['pipelinq'],
				'kind' => 'oauth2-token-set',
				'instanceBaseUrl' => 'http://127.0.0.1:8080',
			],
			provider: [
				'identifier' => 'mastodon',
				'kind' => 'oauth2-token-set',
				'baseUrlFrom' => 'instanceBaseUrl',
				'oauth2' => ['tokenEndpoint' => '/oauth/token'],
				'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
				'allowRules' => [['method' => 'POST', 'pathPattern' => '/api/v1/statuses']],
			],
			secret: null
		);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'POST', path: '/api/v1/statuses');
	}

	public function testAGuardRefusalHappensBeforeAnyTokenEndpointIsContacted(): void {
		$broker = $this->makeBroker(
			// `pipelinq` is not on allowedApps, so Guard 2 must refuse.
			credData: [
				'provider' => 'x',
				'owner' => 'alice',
				'allowedApps' => ['hermiq'],
				'kind' => 'oauth2-token-set',
				'status' => 'active',
			],
			provider: $this->oauth2Provider(),
			secret: null
		);

		try {
			$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'GET', path: '/2/users/me');
			$this->fail('an app that is not allow-listed must be refused');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame(0, $this->refreshCalls, 'a denied caller must never cause a token exchange');
		}
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#requirement-injection-is-selected-by-kind
	 */
	public function testAnInjectOnlyProviderIsStillRefusedByTheProxy(): void {
		$broker = $this->makeBroker(
			credData: ['provider' => 'generic-oauth2', 'owner' => 'alice', 'allowedApps' => ['pipelinq'], 'kind' => 'oauth2-token-set'],
			provider: [
				'identifier' => 'generic-oauth2',
				'kind' => 'oauth2-token-set',
				'inject_only' => true,
				'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
			],
			secret: null
		);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->request(credentialId: 'cred-1', appId: 'pipelinq', method: 'GET', path: '/anything');
	}

	public function testATokenSetIsNeverHandedToAnAppEvenWhenTheEntrySaysInjectOnly(): void {
		// Both halves matter. The entry below is marked inject_only, which for any
		// other kind means "resolveInjectable() is the way in" — so a refusal that
		// merely rested on inject_only being false would hand this app a whole token
		// set, refresh token included, which is the one thing ADR-064 decision #8
		// says the broker must never do. The proxy path refuses the same entry
		// (asserted above), so a catalogue that contradicts itself fails closed on
		// both sides rather than opening one of them.
		$broker = $this->makeBroker(
			credData: ['provider' => 'x', 'owner' => 'alice', 'allowedApps' => ['pipelinq']],
			provider: array_merge($this->oauth2Provider(), ['inject_only' => true]),
			secret: '{"accessToken":"ACCESS_TOKEN_HERE","refreshToken":"REFRESH_TOKEN_HERE"}'
		);

		$this->assertNull(
			$broker->resolveInjectable(credentialId: 'cred-1', appId: 'pipelinq'),
			'an oauth2-token-set credential must never resolve app-side'
		);
	}

	public function testAnOrdinaryInjectOnlySecretStillResolvesAppSide(): void {
		// The regression half: the refusal above must be about the KIND, not about
		// OAuth2 being in the provider's name. generic-oauth2 is how every existing
		// OpenConnector source gets its client secret, and it carries no kind.
		$broker = $this->makeBroker(
			credData: ['provider' => 'generic-oauth2', 'owner' => 'alice', 'allowedApps' => ['pipelinq']],
			provider: [
				'identifier' => 'generic-oauth2',
				'inject_only' => true,
				'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
			],
			secret: 'YOUR_CLIENT_SECRET_HERE'
		);

		$this->assertSame(
			'YOUR_CLIENT_SECRET_HERE',
			$broker->resolveInjectable(credentialId: 'cred-1', appId: 'pipelinq')
		);
	}

	/**
	 * A host-locked OAuth2 catalogue entry.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function oauth2Provider(): array {
		return [
			'identifier' => 'x',
			'kind' => 'oauth2-token-set',
			'baseUrl' => 'https://api.x.com',
			'oauth2' => ['tokenEndpoint' => 'https://api.x.com/2/oauth2/token', 'refreshGrant' => 'refresh_token'],
			'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}'],
			'allowRules' => [
				['method' => 'GET', 'pathPattern' => '/2/users/me'],
				['method' => 'POST', 'pathPattern' => '/2/tweets'],
			],
		];
	}

	/**
	 * Wire a broker with fully mocked collaborators.
	 *
	 * @param array<string, mixed> $credData The credential object's property bag.
	 * @param array<string, mixed>|null $provider The catalogue entry.
	 * @param string|null $secret What the custody leaf returns.
	 * @param boolean $withRefreshService Whether the refresh collaborator is present.
	 *
	 * @return CredentialBrokerService The broker under test.
	 */
	private function makeBroker(
		array $credData,
		?array $provider,
		?string $secret,
		bool $withRefreshService = true,
	): CredentialBrokerService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$entity = new ObjectEntity();
		$entity->setOwner((string)($credData['owner'] ?? 'alice'));
		$entity->setObject($credData);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn($secret);

		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getHeaders')->willReturn([]);
		$response->method('getBody')->willReturn('{}');

		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $uri, array $options) use ($response): IResponse {
				$this->capturedUrl = $uri;
				$this->capturedOptions = $options;
				return $response;
			}
		);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		$refresh = null;
		if ($withRefreshService === true) {
			$refresh = $this->createMock(OAuth2RefreshService::class);
			$refresh->method('accessTokenFor')->willReturnCallback(
				function (OAuth2RefreshTarget $target): string {
					$this->refreshCalls++;
					$this->refreshTarget = $target;
					return 'LIVE_ACCESS_TOKEN';
				}
			);
		}

		return new CredentialBrokerService(
			sources: new CredentialSources(
				objectService: $objectService,
				credentialStore: $store,
				catalogue: $catalogue
			),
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
					oauth2: new OAuth2TokenExchanges(oauth2Refresh: $refresh)
				)
			)
		);
	}
}
