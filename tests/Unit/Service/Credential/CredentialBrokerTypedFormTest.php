<?php

/**
 * The broker's typed form send() refuses and records exactly as request() does.
 *
 * The wrapper request() now delegates to send(BrokerCaller, BrokerOutboundCall), so the
 * guards live in one place. These tests call the typed form directly and pin
 * that each refusal (owner, allowed app, inject-only provider, allow-rule,
 * host lock) still fails closed with the reason request() logs, without any
 * outbound call, and that the acting user keeps its meaning in the audit line:
 * no acting user is recorded as `system`, an empty one as `''`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

final class CredentialBrokerTypedFormTest extends TestCase {

	/**
	 * The outbound calls and log lines, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $trace = [];

	protected function setUp(): void {
		$this->trace = [];
	}//end setUp()

	private function github(): array {
		return [
			'identifier' => 'github',
			'baseUrl' => 'https://api.github.com',
			'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'],
			'allowRules' => [['method' => 'POST', 'pathPattern' => '/repos/*/issues'], ['method' => 'GET', 'pathPattern' => '/user']],
		];
	}//end github()

	/**
	 * A broker over one credential. With a session user it acts for that user; without one
	 * it is a sessionless in-process caller, admitted only through an object grant.
	 *
	 * @param string|null              $sessionUid The session user, or null for a sessionless caller.
	 * @param string                   $ownerUid   The credential's owner.
	 * @param array<string, mixed>     $credential The credential's data.
	 * @param array<string, mixed>     $provider   The provider definition.
	 * @param ObjectGrantResolver|null $grants     The object-grant resolver, if any.
	 *
	 * @return CredentialBrokerService The broker.
	 */
	private function broker(
		?string $sessionUid,
		string $ownerUid,
		array $credential,
		array $provider,
		?ObjectGrantResolver $grants = null
	): CredentialBrokerService {
		$user = null;
		if ($sessionUid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$entity = new ObjectEntity();
		$entity->setUuid('cred-uuid');
		$entity->setOwner($ownerUid);
		$entity->setObject(array_merge(['id' => 'cred-uuid'], $credential));
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn('SECRET123');

		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getHeaders')->willReturn([]);
		$response->method('getBody')->willReturn('{}');
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $uri) use ($response): IResponse {
				$this->trace[] = ['call' => $method, 'uri' => $uri];
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$test   = $this;
		$logger = new class ($test) extends AbstractLogger {
			public function __construct(private CredentialBrokerTypedFormTest $test) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->test->trace[] = ['log' => (string)$level, 'message' => (string)$message, 'context' => $context];
			}
		};

		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('hasAccessToOrganisation')->willReturn(true);

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objects, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $organisations,
				groupManager: null,
				userManager: null,
				objectGrants: $grants
			),
			outbound: new CredentialOutbound(clientService: $clients, logger: $logger)
		);
	}//end broker()

	/**
	 * A grant resolver that grants `use` on the credential to whoever asks.
	 *
	 * @return ObjectGrantResolver The resolver.
	 */
	private function grantsUse(): ObjectGrantResolver {
		$resolver = $this->createMock(ObjectGrantResolver::class);
		$resolver->method('grantCarriesVerb')->willReturn(true);

		return $resolver;
	}//end grantsUse()

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function calls(): array {
		return array_values(array_filter($this->trace, static fn (array $entry): bool => isset($entry['call'])));
	}//end calls()

	/**
	 * @return array<int, string>
	 */
	private function warnings(): array {
		$warnings = array_filter($this->trace, static fn (array $entry): bool => ($entry['log'] ?? '') === 'warning');

		return array_values(array_map(static fn (array $entry): string => $entry['message'], $warnings));
	}//end warnings()

	/**
	 * The acting user the audit line of the one brokered call records.
	 *
	 * @return mixed The recorded acting user.
	 */
	private function auditedActor(): mixed {
		$lines = array_values(
			array_filter(
				$this->trace,
				static fn (array $entry): bool => ($entry['log'] ?? '') === 'info' && str_contains($entry['message'], 'brokered call')
			)
		);
		$this->assertCount(1, $lines, 'one audit line per brokered call');
		$this->assertArrayHasKey('actingUser', $lines[0]['context']);

		return $lines[0]['context']['actingUser'];
	}//end auditedActor()

	public function testEachGuardOfTheTypedFormRefusesAsRequestDoesWithoutAnOutboundCall(): void {
		$injectOnly = ['identifier' => 'generic-apikey', 'inject_only' => true, 'authScheme' => ['header' => 'Authorization', 'template' => '{secret}']];
		$cases      = [
			'owner' => ['bob', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->github(), 'POST', '/repos/x/issues'],
			'allowed app' => ['alice', ['provider' => 'github', 'allowedApps' => ['other']], $this->github(), 'POST', '/repos/x/issues'],
			'inject-only' => ['alice', ['provider' => 'generic-apikey', 'allowedApps' => ['hermiq']], $injectOnly, 'GET', '/anything'],
			'allow-rule' => ['alice', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->github(), 'DELETE', '/repos/x/issues'],
		];

		$reasons = [];
		foreach ($cases as $name => [$owner, $credential, $provider, $method, $path]) {
			$this->trace = [];
			try {
				$this->broker('alice', $owner, $credential, $provider)->send(
					caller: new BrokerCaller(credentialId: 'cred-1', appId: 'hermiq'),
					call: new BrokerOutboundCall(method: $method, path: $path)
				);
				$this->fail($name . ' was allowed');
			} catch (CredentialAccessDeniedException $e) {
				$this->assertSame('Request not permitted', $e->getMessage(), $name);
			}

			$this->assertSame([], $this->calls(), $name . ': nothing left the instance');
			$reasons[$name] = $this->warnings();
		}

		// The same reasons request() is pinned to.
		$golden = json_decode((string)file_get_contents(__DIR__ . '/fixtures/credential-broker-request-refusals.json'), true);
		$this->assertSame($golden, $reasons);
	}//end testEachGuardOfTheTypedFormRefusesAsRequestDoesWithoutAnOutboundCall()

	public function testTheTypedFormHoldsTheHostLock(): void {
		$provider            = $this->github();
		$provider['baseUrl'] = 'api-without-scheme';
		$broker = $this->broker('alice', 'alice', ['provider' => 'github', 'allowedApps' => ['hermiq']], $provider);

		try {
			$broker->send(
				caller: new BrokerCaller(credentialId: 'cred-1', appId: 'hermiq'),
				call: new BrokerOutboundCall(method: 'GET', path: '/user')
			);
			$this->fail('a provider without a host was proxied');
		} catch (CredentialAccessDeniedException $e) {
			$this->assertSame('Request not permitted', $e->getMessage());
		}

		$this->assertSame([], $this->calls());
		$this->assertStringContainsString('host-lock violation', implode(' ', $this->warnings()));
	}//end testTheTypedFormHoldsTheHostLock()

	public function testTheAllowedTypedCallIsHostLocked(): void {
		$broker = $this->broker('alice', 'alice', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->github());

		$result = $broker->send(
			caller: new BrokerCaller(credentialId: 'cred-1', appId: 'hermiq'),
			call: new BrokerOutboundCall(method: 'post', path: '/repos/Conduction/issues')
		);

		$this->assertSame(200, $result['status']);
		$this->assertSame([['call' => 'POST', 'uri' => 'https://api.github.com/repos/Conduction/issues']], $this->calls());
		$this->assertSame('alice', $this->auditedActor(), 'a session user is the audited actor');
	}//end testTheAllowedTypedCallIsHostLocked()

	public function testNoActingUserIsAuditedAsSystem(): void {
		$broker = $this->broker(null, 'bob', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->github(), $this->grantsUse());

		$broker->send(caller: new BrokerCaller(credentialId: 'cred-1', appId: 'hermiq'), call: new BrokerOutboundCall(method: 'GET', path: '/user'));

		$this->assertCount(1, $this->calls());
		$this->assertSame('system', $this->auditedActor());
	}//end testNoActingUserIsAuditedAsSystem()

	public function testAnEmptyActingUserIsAuditedAsEmpty(): void {
		$broker = $this->broker(null, 'bob', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->github(), $this->grantsUse());

		$broker->send(
			caller: new BrokerCaller(credentialId: 'cred-1', appId: 'hermiq', actingUserId: ''),
			call: new BrokerOutboundCall(method: 'GET', path: '/user')
		);

		$this->assertCount(1, $this->calls());
		$this->assertSame('', $this->auditedActor());
	}//end testAnEmptyActingUserIsAuditedAsEmpty()

	public function testRequestAuditsTheActingUserAsTheTypedFormDoes(): void {
		$broker = $this->broker(null, 'bob', ['provider' => 'github', 'allowedApps' => ['hermiq']], $this->github(), $this->grantsUse());
		$broker->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user');
		$this->assertSame('system', $this->auditedActor());

		$this->trace = [];
		$broker->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user', actingUserId: '');
		$this->assertSame('', $this->auditedActor());
	}//end testRequestAuditsTheActingUserAsTheTypedFormDoes()
}//end class
