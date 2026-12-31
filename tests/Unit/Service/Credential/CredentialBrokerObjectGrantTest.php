<?php

/**
 * Guard 1d of the credential broker: an object grant carrying `use` admits.
 *
 * No test reached this guard. A personal credential of another user is
 * spendable by the acting user only when a grant on the credential object
 * carries the verb `use` (a plain read grant is not enough), the grant lies
 * within the credential's organisation, and the broker has a grant resolver at
 * all; without one it fails closed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-26-object-level-sharing-and-private-scope/tasks.md#8.4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class CredentialBrokerObjectGrantTest extends TestCase {
	/** @var integer How many calls left the instance. */
	private int $sent = 0;

	/** @var array<int, array{?string, string, string}> The grant questions asked: user, object, verb. */
	private array $asked = [];

	protected function setUp(): void {
		$this->sent  = 0;
		$this->asked = [];
	}//end setUp()

	/**
	 * A grant resolver that grants only the given verb on the credential, to alice.
	 *
	 * @param string|null $verb The verb the grant carries, or null for no grant.
	 *
	 * @return ObjectGrantResolver The resolver.
	 */
	private function grants(?string $verb): ObjectGrantResolver {
		$resolver = $this->createMock(ObjectGrantResolver::class);
		$resolver->method('grantCarriesVerb')->willReturnCallback(
			function (GrantLookup $lookup, string $asked) use ($verb): bool {
				$this->asked[] = [$lookup->userId, $lookup->objectUuid, $asked];

				return $verb !== null && $asked === $verb && $lookup->userId === 'alice' && $lookup->objectUuid === 'cred-uuid';
			}
		);

		return $resolver;
	}//end grants()

	private function broker(
		?ObjectGrantResolver $grants,
		array $credential = [],
		bool $inTenant = true,
		string $uuid = 'cred-uuid',
		?LoggerInterface $logger = null,
		?\Throwable $lookupFails = null
	): CredentialBrokerService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		// A personal credential of bob's, not shared with anyone.
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setOwner('bob');
		$entity->setObject(array_merge(['provider' => 'github', 'owner' => 'bob', 'allowedApps' => ['hermiq']], $credential));

		$objects = $this->createMock(ObjectService::class);
		if ($lookupFails !== null) {
			$objects->method('find')->willThrowException($lookupFails);
		} else {
			$objects->method('find')->willReturn($entity);
		}

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn(
			[
				'identifier' => 'github',
				'baseUrl' => 'https://api.github.com',
				'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'],
				'allowRules' => [['method' => 'GET', 'pathPattern' => '/user']],
			]
		);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn('BOBS_SECRET');

		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getHeaders')->willReturn([]);
		$response->method('getBody')->willReturn('{}');
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function () use ($response): IResponse {
				$this->sent++;
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('hasAccessToOrganisation')->willReturn($inTenant);

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objects, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $organisations,
				groupManager: null,
				userManager: null,
				objectGrants: $grants
			),
			outbound: new CredentialOutbound(clientService: $clients, logger: ($logger ?? $this->createMock(LoggerInterface::class)))
		);
	}//end broker()

	private function refused(CredentialBrokerService $broker): void {
		try {
			$broker->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user');
			self::fail('the call must be refused');
		} catch (CredentialAccessDeniedException $e) {
			self::assertSame(0, $this->sent, 'nothing left the instance');
		}
	}//end refused()

	public function testAGrantCarryingUseAdmitsAnotherUsersCredential(): void {
		$this->broker($this->grants('use'))->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user');

		self::assertSame(1, $this->sent);
		self::assertSame([['alice', 'cred-uuid', 'use']], $this->asked, 'the broker asks for use, for the acting user, on the credential object');
	}//end testAGrantCarryingUseAdmitsAnotherUsersCredential()

	public function testAReadGrantDoesNotAdmit(): void {
		$this->refused($this->broker($this->grants('read')));
	}//end testAReadGrantDoesNotAdmit()

	public function testWithoutAGrantResolverTheGuardFailsClosed(): void {
		$this->refused($this->broker(null));
	}//end testWithoutAGrantResolverTheGuardFailsClosed()

	public function testAGrantOutsideTheCredentialsOrganisationDoesNotAdmit(): void {
		$this->refused($this->broker($this->grants('use'), ['organisation' => 'org-other'], inTenant: false));
		self::assertSame([], $this->asked, 'the tenant edge is checked before the grant is asked');
	}//end testAGrantOutsideTheCredentialsOrganisationDoesNotAdmit()

	public function testAGrantInsideTheCredentialsOrganisationAdmits(): void {
		$this->broker($this->grants('use'), ['organisation' => 'org-own'], inTenant: true)
			->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user');

		self::assertSame(1, $this->sent);
	}//end testAGrantInsideTheCredentialsOrganisationAdmits()
	public function testALookupThatThrowsIsLoggedWithItsReasonAndStillDenies(): void {
		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string|\Stringable $message, array $context = []) use (&$warnings): void {
				$warnings[(string)$message] = $context;
			}
		);

		$broker = $this->broker(null, [], true, 'cred-uuid', $logger, new \RuntimeException('magic table locked'));

		try {
			$broker->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user');
			self::fail('the call must be refused');
		} catch (CredentialAccessDeniedException $e) {
			self::assertSame('Request not permitted', $e->getMessage(), 'the caller learns nothing about why');
			self::assertSame(0, $this->sent);
		}

		$context = ($warnings['[CredentialBrokerService] the credential lookup threw; treating as not found'] ?? null);
		self::assertNotNull($context, 'the reason the lookup failed is logged, not collapsed into not found');
		self::assertSame('cred-1', $context['credential']);
		self::assertSame('magic table locked', $context['reason']);
		self::assertSame(\RuntimeException::class, $context['class']);
	}//end testALookupThatThrowsIsLoggedWithItsReasonAndStillDenies()
}//end class
