<?php

/**
 * The broker sets and unsets fields of a JSON-document credential atomically (credential-field-update).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialFieldChanges;
use OCA\OpenRegister\Service\Credential\CredentialFieldConflictException;
use OCA\OpenRegister\Service\Credential\CredentialLock;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\InjectableSecretWriter;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretReader;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretWriter;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\Http\Client\IClientService;
use OCP\ICacheFactory;
use OCP\IMemcache;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/**
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWriter::class)]
#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialFieldChanges::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSlot::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
class CredentialBrokerFieldUpdateTest extends TestCase {

	/**
	 * A synthetic secret no log line may contain.
	 */
	private const SECRET = 'whsec-synthetic-0123456789';

	/**
	 * The vault, owner|uuid to secret.
	 *
	 * @var array<string, string>
	 */
	private array $vault = [];

	/**
	 * The distributed cache the lock lives in, key to value.
	 *
	 * @var array<string, mixed>
	 */
	private array $cache = [];

	/**
	 * Every log line, with its context encoded.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * Runs inside the store's next read, once: another writer acting between this writer's read and write.
	 *
	 * @var callable|null
	 */
	private $duringRead = null;

	/**
	 * A store keyed by user, whose read can run another writer in between.
	 *
	 * @param string $sessionUid The signed-in user, '' for none.
	 *
	 * @return CredentialStore
	 */
	private function store(string $sessionUid): CredentialStore {
		$vault = &$this->vault;
		$duringRead = &$this->duringRead;

		return new class($vault, $duringRead, $sessionUid) implements CredentialStore, OwnerVaultSecretReader, OwnerVaultSecretWriter {
			/**
			 * @param array<string, string> $vault
			 */
			public function __construct(private array &$vault, private mixed &$duringRead, private string $sessionUid) {
			}

			public function get(string $uuid, string $scope = 'personal'): ?string {
				return $this->read(key: ($scope === 'organisation' ? '' : $this->sessionUid) . '|' . $uuid);
			}

			public function put(string $uuid, #[\SensitiveParameter] string $secret, string $scope = 'personal'): void {
				$this->vault[($scope === 'organisation' ? '' : $this->sessionUid) . '|' . $uuid] = $secret;
			}

			public function delete(string $uuid, string $scope = 'personal'): void {
				unset($this->vault[($scope === 'organisation' ? '' : $this->sessionUid) . '|' . $uuid]);
			}

			public function getForOwner(string $uuid, string $ownerUid): ?string {
				return $this->read(key: $ownerUid . '|' . $uuid);
			}

			public function getFieldsForOwner(string $uuid, string $ownerUid): ?array {
				return null;
			}

			public function putForOwner(string $uuid, #[\SensitiveParameter] string $secret, string $ownerUid): void {
				$this->vault[$ownerUid . '|' . $uuid] = $secret;
			}

			private function read(string $key): ?string {
				$value = $this->vault[$key] ?? null;
				if ($this->duringRead !== null) {
					$other = $this->duringRead;
					$this->duringRead = null;
					$other();
				}

				return $value;
			}
		};
	}

	/**
	 * A lock over a distributed cache with an atomic add, like a real memcache.
	 *
	 * @return CredentialLock
	 */
	private function lock(): CredentialLock {
		$cache = &$this->cache;
		$memcache = $this->createMock(IMemcache::class);
		$memcache->method('add')->willReturnCallback(
			static function (string $key, mixed $value) use (&$cache): bool {
				if (array_key_exists($key, $cache) === true) {
					return false;
				}

				$cache[$key] = $value;
				return true;
			}
		);
		$memcache->method('remove')->willReturnCallback(
			static function (string $key) use (&$cache): bool {
				unset($cache[$key]);
				return true;
			}
		);
		// The holder never finishes within a waiter's poll here, so a waiter retries at once.
		$memcache->method('hasKey')->willReturn(false);

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($memcache);

		return new CredentialLock($factory, $this->logger());
	}

	/**
	 * A logger that records every line with its context.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logged = &$this->logged;

		return new class($logged) extends AbstractLogger {
			/**
			 * @param list<string> $logged
			 */
			public function __construct(private array &$logged) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->logged[] = $message . ' ' . json_encode($context);
			}
		};
	}

	/**
	 * A broker over one credential `cred-1` owned by `alice`.
	 *
	 * @param string               $sessionUid The signed-in user, '' for none.
	 * @param array<string, mixed> $provider   The catalogue entry.
	 *
	 * @return CredentialBrokerService
	 */
	private function broker(string $sessionUid, array $provider): CredentialBrokerService {
		$session = $this->createMock(IUserSession::class);
		if ($sessionUid !== '') {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
			$session->method('getUser')->willReturn($user);
		}

		$entity = new ObjectEntity();
		$entity->setUuid('cred-1');
		$entity->setOwner('alice');
		$entity->setObject(['provider' => 'x', 'allowedApps' => ['integriq'], 'owner' => 'alice']);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);

		$store = $this->store(sessionUid: $sessionUid);

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(userSession: $session, organisationService: $this->createMock(OrganisationService::class)),
			outbound: new CredentialOutbound(
				clientService: $this->createMock(IClientService::class),
				logger: $this->logger(),
				tokens: new CredentialTokenSources(secretWriter: new InjectableSecretWriter(store: $store, lock: $this->lock()))
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function injectOnly(): array {
		return ['identifier' => 'generic-apikey', 'inject_only' => true];
	}

	/**
	 * The stored document of `cred-1` in alice's vault.
	 *
	 * @return array<string, mixed>
	 */
	private function document(): array {
		return json_decode($this->vault['alice|cred-1'], true);
	}

	/**
	 * Set and unset change only the named fields; the rest, nested objects included, is kept byte for byte.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-provider-issued-secret-completes-an-existing-credential
	 */
	public function testSetAndUnsetKeepTheOtherFields(): void {
		$this->vault = ['alice|cred-1' => '{"appId":"42","privateKey":"k","permissions":{},"events":[],"pending":true}'];
		$broker = $this->broker('alice', self::injectOnly());

		$version = $broker->updateInjectableFields(
			new InjectableSecretRequest('cred-1', 'integriq'),
			new CredentialFieldChanges(set: ['installationId' => 7, 'webhookSecret' => self::SECRET], unset: ['pending', 'absent'])
		);

		$this->assertSame(
			'{"appId":"42","privateKey":"k","permissions":{},"events":[],"installationId":7,"webhookSecret":"' . self::SECRET . '"}',
			$this->vault['alice|cred-1']
		);
		$this->assertSame(hash('sha256', $this->vault['alice|cred-1']), $version);
		$this->assertSame($this->vault['alice|cred-1'], $broker->resolveInjectable('cred-1', 'integriq'));
	}

	/**
	 * Without a session, a personal credential is updated in its owner's vault.
	 */
	public function testWithoutASessionTheOwnersVaultIsUpdated(): void {
		$this->vault = ['alice|cred-1' => '{"a":1}'];

		$this->broker('', self::injectOnly())->updateInjectableFields(
			new InjectableSecretRequest('cred-1', 'integriq', 'alice'),
			new CredentialFieldChanges(set: ['b' => 2])
		);

		$this->assertSame(['alice|cred-1' => '{"a":1,"b":2}'], $this->vault);
	}

	/**
	 * Nothing stored yet starts an empty document.
	 */
	public function testNothingStoredStartsAnEmptyDocument(): void {
		$this->broker('alice', self::injectOnly())->updateInjectableFields(
			new InjectableSecretRequest('cred-1', 'integriq'),
			new CredentialFieldChanges(set: ['installationId' => '9'])
		);

		$this->assertSame(['installationId' => '9'], $this->document());
	}

	/**
	 * Two writers completing different fields one after the other both keep their field.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-concurrent-field-updates-lose-nothing
	 */
	public function testAWriterThatLosesTheLockLosesNothingAndRetries(): void {
		$this->vault = ['alice|cred-1' => '{"appId":"42"}'];
		$broker = $this->broker('alice', self::injectOnly());
		$request = new InjectableSecretRequest('cred-1', 'integriq');

		// Writer B tries to complete its field while writer A holds the lock between its read and write.
		$refused = null;
		$this->duringRead = function () use ($broker, $request, &$refused): void {
			try {
				$broker->updateInjectableFields($request, new CredentialFieldChanges(set: ['webhookSecret' => self::SECRET]));
			} catch (CredentialFieldConflictException $e) {
				$refused = $e;
			}
		};

		$broker->updateInjectableFields($request, new CredentialFieldChanges(set: ['installationId' => 7]));

		$this->assertInstanceOf(CredentialFieldConflictException::class, $refused, 'B must not write while A holds the lock');
		$this->assertSame(['appId' => '42', 'installationId' => 7], $this->document());
		$this->assertSame([], $this->cache, 'A released the lock');

		$broker->updateInjectableFields($request, new CredentialFieldChanges(set: ['webhookSecret' => self::SECRET]));
		$this->assertSame(['appId' => '42', 'installationId' => 7, 'webhookSecret' => self::SECRET], $this->document());
	}

	/**
	 * A caller passing the version it read is refused once the document changed since, and nothing is written.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-stale-version-is-refused
	 */
	public function testAStaleVersionIsRefused(): void {
		$this->vault = ['alice|cred-1' => '{"a":1}'];
		$broker = $this->broker('alice', self::injectOnly());
		$request = new InjectableSecretRequest('cred-1', 'integriq');
		$read = hash('sha256', '{"a":1}');

		$current = $broker->updateInjectableFields($request, new CredentialFieldChanges(set: ['b' => 2], expectedVersion: $read));

		try {
			$broker->updateInjectableFields($request, new CredentialFieldChanges(set: ['c' => 3], expectedVersion: $read));
			$this->fail('a stale version was written');
		} catch (CredentialFieldConflictException) {
			$this->assertSame(['a' => 1, 'b' => 2], $this->document());
		}

		$broker->updateInjectableFields($request, new CredentialFieldChanges(set: ['c' => 3], expectedVersion: $current));
		$this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $this->document());
		$this->assertSame([], $this->cache, 'the lock is released after a refusal too');
	}

	/**
	 * A stored value that is not a JSON object is never overwritten by a field update.
	 */
	public function testAPlainSecretIsNotTurnedIntoADocument(): void {
		$this->vault = ['alice|cred-1' => 'plain-api-key'];

		try {
			$this->broker('alice', self::injectOnly())->updateInjectableFields(
				new InjectableSecretRequest('cred-1', 'integriq'),
				new CredentialFieldChanges(set: ['a' => 1])
			);
			$this->fail('a plain secret was overwritten');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame(['alice|cred-1' => 'plain-api-key'], $this->vault);
		}
	}

	/**
	 * Valid JSON that is not an object (a list, a string, a number) is refused just like a plain secret.
	 */
	public function testJsonThatIsNotAnObjectIsNotTurnedIntoADocument(): void {
		foreach (['["a","b"]', '"just-a-string"', '42'] as $stored) {
			$this->vault = ['alice|cred-1' => $stored];

			try {
				$this->broker('alice', self::injectOnly())->updateInjectableFields(
					new InjectableSecretRequest('cred-1', 'integriq'),
					new CredentialFieldChanges(set: ['a' => 1])
				);
				$this->fail('the stored JSON ' . $stored . ' was overwritten');
			} catch (CredentialAccessDeniedException $refused) {
				$this->assertSame('The credential does not hold a JSON object, so its fields cannot be updated.', $refused->getMessage());
				$this->assertSame(['alice|cred-1' => $stored], $this->vault);
			}
		}
	}

	/**
	 * An app not on the allowed list, a proxy credential and a token set are refused, and nothing changes.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-an-app-not-on-the-allowed-list-cannot-update-fields
	 */
	public function testGuardsRefuseAndNothingChanges(): void {
		$this->vault = ['alice|cred-1' => '{"a":1}'];
		$proxy = ['identifier' => 'proxied', 'baseUrl' => 'https://api.example.invalid', 'allowRules' => []];
		$tokenSet = self::injectOnly() + ['kind' => 'oauth2-token-set'];
		$vaultConnection = self::injectOnly() + ['kind' => 'outside-vault'];
		$cases = [
			[self::injectOnly(), 'pipelinq'],
			[$proxy, 'integriq'],
			[$tokenSet, 'integriq'],
			[$vaultConnection, 'integriq'],
		];

		$refused = 0;
		foreach ($cases as [$provider, $app]) {
			try {
				$this->broker('alice', $provider)->updateInjectableFields(
					new InjectableSecretRequest('cred-1', $app),
					new CredentialFieldChanges(set: ['a' => 2])
				);
			} catch (CredentialAccessDeniedException) {
				$refused++;
			}
		}

		$this->assertSame(4, $refused);
		$this->assertSame(['alice|cred-1' => '{"a":1}'], $this->vault);
	}

	/**
	 * Every update writes one audit line with the field names and the result, and never a value.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-the-audit-line-names-fields-never-values
	 */
	public function testTheAuditLineNamesFieldsNeverValues(): void {
		$this->vault = ['alice|cred-1' => '{"old":"' . self::SECRET . '"}'];
		$broker = $this->broker('', self::injectOnly());

		$broker->updateInjectableFields(
			new InjectableSecretRequest('cred-1', 'integriq', 'alice'),
			new CredentialFieldChanges(set: ['webhookSecret' => self::SECRET], unset: ['old'])
		);
		try {
			$broker->updateInjectableFields(
				new InjectableSecretRequest('cred-1', 'pipelinq', 'alice'),
				new CredentialFieldChanges(set: ['webhookSecret' => self::SECRET])
			);
		} catch (CredentialAccessDeniedException) {
		}

		$audit = array_values(array_filter($this->logged, static fn (string $line): bool => str_contains($line, 'credential fields updated')));
		$this->assertCount(2, $audit);
		$this->assertStringContainsString('"credential":"cred-1","app":"integriq","actingUser":"alice","set":["webhookSecret"],"unset":["old"],"result":"updated"', $audit[0]);
		$this->assertStringContainsString('"app":"pipelinq"', $audit[1]);
		$this->assertStringContainsString('"result":"refused: ' . str_replace('\\', '\\\\', CredentialAccessDeniedException::class) . '"', $audit[1]);
		foreach ($this->logged as $line) {
			$this->assertStringNotContainsString(self::SECRET, $line);
		}
	}

	/**
	 * A change set that names nothing, an empty name or a field both set and unset is refused before any read.
	 */
	public function testAMalformedChangeSetIsRefused(): void {
		$refused = 0;
		foreach ([[[], []], [['' => 1], []], [['a' => 1], ['a']]] as [$set, $unset]) {
			try {
				new CredentialFieldChanges(set: $set, unset: $unset);
			} catch (CredentialAccessDeniedException) {
				$refused++;
			}
		}

		$this->assertSame(3, $refused);
	}
}
