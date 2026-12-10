<?php

/**
 * CredentialBrokerService refuses what the other broker tests leave unrun.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialMint;
use OCA\OpenRegister\Service\Credential\CredentialMintOptions;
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
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Fail-closed branches of the broker's guards, path and host checks, and secret injection.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialBrokerRefusalBranchesTest extends TestCase {

	/** @var list<string> The URLs that left the instance. */
	private array $sent = [];

	/** @var list<string> The broker's warning lines, which name why a call was denied. */
	private array $denials = [];

	private const PROVIDER = [
		'identifier' => 'github',
		'baseUrl'    => 'https://api.github.com',
		'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'],
		'allowRules' => [['method' => 'GET', 'pathPattern' => '/user']],
	];

	/**
	 * @param array<string, mixed>      $credential  The credential's own fields over alice's personal github credential.
	 * @param array<string, mixed>      $provider    The catalogue entry.
	 * @param string|null               $secret      What the store holds.
	 * @param string|null               $sessionUid  The session user, or none.
	 * @param array{IGroupManager, IUserManager}|null $directory Group and user managers.
	 * @param mixed                     $body        The upstream response body.
	 */
	private function broker(
		array $credential=[],
		array $provider=self::PROVIDER,
		?string $secret='SECRET',
		?string $sessionUid='alice',
		?array $directory=null,
		?ObjectGrantResolver $grants=null,
		mixed $body='{}',
		string $uuid='cred-uuid'
	): CredentialBrokerService {
		$session = $this->createMock(IUserSession::class);
		if ($sessionUid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
			$session->method('getUser')->willReturn($user);
		}

		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setOwner((string)($credential['owner'] ?? 'alice'));
		$entity->setObject(array_merge(['provider' => 'github', 'owner' => 'alice', 'allowedApps' => ['hermiq']], $credential));
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn($secret);

		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getHeaders')->willReturn([]);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $url) use ($response): IResponse {
				$this->sent[] = $url;
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context=[]): void {
				$this->denials[] = (string)($context['reason'] ?? $message);
			}
		);

		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('hasAccessToOrganisation')->willReturn(true);

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objects, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $organisations,
				groupManager: $directory[0] ?? null,
				userManager: $directory[1] ?? null
			),
			outbound: new CredentialOutbound(clientService: $clients, logger: $logger, oauth2Refresh: null),
			objectGrants: $grants
		);
	}

	private function refused(callable $call): void {
		try {
			$call();
			self::fail('the call must be refused');
		} catch (CredentialAccessDeniedException $e) {
			self::assertSame([], $this->sent, 'nothing left the instance');
		}
	}

	private function deniedBecause(string $reason): void {
		self::assertNotEmpty(
			array_filter($this->denials, static fn (string $line): bool => str_contains($line, $reason)),
			'denied for "'.$reason.'"; logged: '.json_encode($this->denials)
		);
	}

	private static function get(CredentialBrokerService $broker, string $path='/user'): array {
		return $broker->request(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: $path);
	}

	public function testACredentialWithNoStoredSecretIsRefusedBeforeAnythingIsSent(): void {
		$broker = $this->broker(secret: null);

		$this->refused(static fn () => self::get($broker));
		$this->deniedBecause('no secret stored for credential');
	}

	public function testAPathThatIsNotSingleSlashRootedIsRefused(): void {
		foreach (['', 'user', '//evil.example/user'] as $path) {
			$broker = $this->broker();
			$this->refused(static fn () => self::get($broker, $path));
		}

		$this->deniedBecause('path must be a single-slash-rooted relative path');
	}

	public function testAProviderNamingAnUnknownSourceForItsHostIsRefused(): void {
		$broker = $this->broker(provider: ['baseUrlFrom' => 'callerHeader'] + self::PROVIDER);

		$this->refused(static fn () => self::get($broker));
		$this->deniedBecause('unsupported baseUrlFrom "callerHeader"');
	}

	public function testAProviderWithoutAHostIsAHostLockViolation(): void {
		$provider = self::PROVIDER;
		unset($provider['baseUrl']);
		$broker = $this->broker(provider: $provider);

		$this->refused(static fn () => self::get($broker));
		$this->deniedBecause('host-lock violation for provider host ""');
	}

	public function testAMalformedAllowRuleIsPassedOverAndTheNextRuleStillAdmits(): void {
		$provider               = self::PROVIDER;
		$provider['allowRules'] = ['GET /user', null, ['method' => 'get', 'pathPattern' => '/user']];

		self::get($this->broker(provider: $provider));

		$this->assertSame(['https://api.github.com/user'], $this->sent);
	}

	public function testAStreamedResponseBodyIsReadIntoTheAnswer(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, '{"login":"alice"}');
		rewind($stream);

		$answer = self::get($this->broker(body: $stream));

		$this->assertSame('{"login":"alice"}', $answer['body']);
	}

	public function testAnOrganisationCredentialThatNamesNoOrganisationIsRefused(): void {
		$broker = $this->broker(credential: ['scope' => 'organisation', 'owner' => 'bob']);

		$this->refused(static fn () => self::get($broker));
		$this->deniedBecause('organisation credential has no organisation');
	}

	public function testAnObjectGrantIsNotAskedForACredentialWithoutAUuid(): void {
		$grants = $this->createMock(ObjectGrantResolver::class);
		$grants->expects($this->never())->method('grantCarriesVerb');
		$broker = $this->broker(credential: ['owner' => 'bob'], grants: $grants, uuid: '');

		$this->refused(static fn () => self::get($broker));
	}

	/**
	 * @return array{IGroupManager, IUserManager}
	 */
	private function directory(?string $knownUid, array $groups): array {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid) use ($knownUid): ?IUser {
				if ($uid !== $knownUid) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				return $user;
			}
		);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		return [$groupManager, $users];
	}

	private static function sharedWithFinance(): array {
		return ['owner' => 'bob', 'sharedWith' => [['type' => 'group', 'id' => 'finance', 'permission' => 'use']]];
	}

	public function testABackgroundCallForAMemberOfASharedGroupIsAdmittedThroughTheUserDirectory(): void {
		$broker = $this->broker(credential: self::sharedWithFinance(), directory: $this->directory('carol', ['finance']));

		$broker->requestForBackgroundUser(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user', actingUserId: 'carol');

		$this->assertSame(['https://api.github.com/user'], $this->sent);
	}

	public function testABackgroundCallForAUserTheDirectoryDoesNotKnowGetsNoGroupAndIsRefused(): void {
		$broker = $this->broker(credential: self::sharedWithFinance(), directory: $this->directory(null, ['finance']));

		$this->refused(static fn () => $broker->requestForBackgroundUser(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user', actingUserId: 'carol'));
	}

	public function testASessionlessShareOfAnOrganisationCredentialNeedsTheAssertedOrganisation(): void {
		$credential = ['organisation' => 'org-1', 'sharedWith' => [['type' => 'user', 'id' => 'carol', 'permission' => 'use']]] + self::sharedWithFinance();
		$broker     = $this->broker(credential: $credential, directory: $this->directory('carol', []));

		$this->refused(static fn () => $broker->requestForBackgroundUser(credentialId: 'cred-1', appId: 'hermiq', method: 'GET', path: '/user', actingUserId: 'carol'));
	}

	public function testMintingAnOutsideVaultCredentialWhereNoOutsideVaultIsWiredIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Outside vault credentials are not available on this instance');

		$this->broker()->mintCredential(
			mint: new CredentialMint(
				name: 'Zaaksysteem',
				provider: 'github',
				owner: 'alice',
				metadata: ['custody' => 'outside', 'vaultRef' => ['connection' => 'conn-1', 'path' => 'p', 'key' => 'k']]
			),
			options: new CredentialMintOptions(allowedApps: ['hermiq'])
		);
	}

	public function testAnOutsideVaultCredentialOfATokenSetProviderIsRefused(): void {
		$broker = $this->broker(
			credential: ['custody' => 'outside', 'vaultRef' => ['connection' => 'conn-1', 'path' => 'p', 'key' => 'k']],
			provider: ['kind' => 'oauth2-token-set'] + self::PROVIDER
		);

		$this->refused(static fn () => self::get($broker));
		$this->deniedBecause('only a secret-kind credential can be held in an outside vault');
	}
}
