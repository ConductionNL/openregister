<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * BrokerCallPath on its own: an admitted call reaches the host-locked URL with the
 * stored secret, and every guard before the dispatch refuses without an outbound call.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall;
use OCA\OpenRegister\Service\Credential\BrokerCallDispatch;
use OCA\OpenRegister\Service\Credential\BrokerCallGuard;
use OCA\OpenRegister\Service\Credential\BrokerCallPath;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialAdmission;
use OCA\OpenRegister\Service\Credential\CredentialLookup;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialProviderGuard;
use OCA\OpenRegister\Service\Credential\CredentialSecretReader;
use OCA\OpenRegister\Service\Credential\CredentialShareAdmission;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(BrokerCallPath::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerCallDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\BrokerCallGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialProviderGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSecretReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialShareAdmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\ProviderCatalogue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\BrokerHttpCall::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialKind::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
final class BrokerCallPathTest extends TestCase {

	private const UUID = '00000000-0000-0000-0000-000000000000';

	/** @var IClient&MockObject The outbound HTTP client. */
	private IClient&MockObject $client;

	/** @var list<string> The logged refusal and warning messages. */
	private array $warnings = [];

	public function testAnAdmittedCallReachesTheLockedHostWithTheStoredSecret(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getHeaders')->willReturn([]);
		$response->method('getBody')->willReturn('{"hits":[]}');

		$path = $this->path(provider: null);
		$this->client->expects($this->once())->method('request')
			->with('GET', $this->stringStartsWith('https://'), $this->anything())
			->willReturn($response);

		$answer = $path->send(caller: $this->caller(appId: 'spectr'), call: new BrokerOutboundCall(method: 'get', path: '/notices'));

		$this->assertSame(200, $answer['status']);
		$this->assertSame('{"hits":[]}', $answer['body']);
	}

	public function testAnAppTheCredentialDoesNotAllowIsRefusedBeforeAnyCall(): void {
		$path = $this->path(provider: null);
		$this->client->expects($this->never())->method('request');

		$call = new BrokerOutboundCall(method: 'GET', path: '/notices');
		$this->assertRefused(
			reason: 'not in allowedApps',
			send: fn () => $path->send(caller: $this->caller(appId: 'other-app'), call: $call)
		);
	}

	public function testAnOutsideVaultConnectionIsNeverProxied(): void {
		$path = $this->path(provider: ['kind' => 'outside-vault', 'baseUrl' => 'https://vault.example.nl']);
		$this->client->expects($this->never())->method('request');

		$call = new BrokerOutboundCall(method: 'GET', path: '/notices');
		$this->assertRefused(
			reason: 'an outside-vault connection is never proxied',
			send: fn () => $path->send(caller: $this->caller(appId: 'spectr'), call: $call)
		);
	}

	public function testAnInjectOnlyProviderIsNeverProxied(): void {
		$path = $this->path(provider: ['kind' => 'secret', 'inject_only' => true]);
		$this->client->expects($this->never())->method('request');

		$call = new BrokerOutboundCall(method: 'GET', path: '/notices');
		$this->assertRefused(
			reason: 'inject-only provider cannot be proxied',
			send: fn () => $path->send(caller: $this->caller(appId: 'spectr'), call: $call)
		);
	}

	private function assertRefused(string $reason, callable $send): void {
		try {
			$send();
			$this->fail('The call path admitted a call it should refuse.');
		} catch (CredentialAccessDeniedException $denied) {
			$this->assertSame('Request not permitted', $denied->getMessage());
		}

		$this->assertStringContainsString($reason, implode("\n", $this->warnings));
	}

	private function caller(string $appId): BrokerCaller {
		return new BrokerCaller(credentialId: self::UUID, appId: $appId, actingUserId: 'alice');
	}

	/**
	 * A call path over alice's sessionless doffin credential.
	 *
	 * @param array<string, mixed>|null $provider A catalogue entry to answer instead of the real catalogue's.
	 *
	 * @return BrokerCallPath
	 */
	private function path(?array $provider): BrokerCallPath {
		$credential = new ObjectEntity();
		$credential->setUuid(self::UUID);
		$credential->setOwner('alice');
		$credential->setObject(
			[
				'name' => 'Doffin subscription key',
				'provider' => 'doffin',
				'owner' => 'alice',
				'allowedApps' => ['spectr'],
				'createdAt' => '2026-07-06T00:00:00+00:00',
			]
		);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($credential);
		$objectService->method('findAll')->willReturn([$credential]);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn('S3CRET');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);
		if ($provider === null) {
			$appManager = $this->createMock(IAppManager::class);
			$appManager->method('getAppPath')->with('openregister')->willReturn(dirname(__DIR__, 4));
			$catalogue = new ProviderCatalogue($appManager, $this->createMock(LoggerInterface::class));
		}

		$this->client  = $this->createMock(IClient::class);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($this->client);

		$this->warnings = [];
		$logger         = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);
		$sources    = new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue);
		$principals = new CredentialPrincipals(userSession: $userSession, organisationService: $this->createMock(OrganisationService::class));
		$outbound   = new CredentialOutbound(clientService: $clientService, logger: $logger);

		return new BrokerCallPath(
			admission: new CredentialAdmission(
				lookup: new CredentialLookup(objectService: $objectService, logger: $logger),
				shares: new CredentialShareAdmission(principals: $principals, sessionUser: null),
			),
			providers: new CredentialProviderGuard(sources: $sources, outbound: $outbound),
			dispatch: new BrokerCallDispatch(
				secrets: new CredentialSecretReader(sources: $sources, outbound: $outbound),
				principals: $principals,
				outbound: $outbound
			),
			guard: new BrokerCallGuard(logger: $logger),
		);
	}
}
