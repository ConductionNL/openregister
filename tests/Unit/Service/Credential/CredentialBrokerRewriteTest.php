<?php

/**
 * The broker rewrites an inject-only secret in place (broker-rewrites-an-injectable-secret-in-place).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialLock;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\InjectableSecretWriter;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretReader;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretWriter;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\Http\Client\IClientService;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWriter::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSlot::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWrites::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
class CredentialBrokerRewriteTest extends TestCase {

	/**
	 * The vault, owner|uuid to secret; the store below reads and writes it.
	 *
	 * @var array<string, string>
	 */
	private array $vault = [];

	/**
	 * A store keyed by user, like Nextcloud's vault: plain put/get use the signed-in user.
	 *
	 * @param string $sessionUid The signed-in user, '' for none.
	 *
	 * @return CredentialStore
	 */
	private function store(string $sessionUid): CredentialStore {
		$vault = &$this->vault;

		return new class($vault, $sessionUid) implements CredentialStore, OwnerVaultSecretReader, OwnerVaultSecretWriter {
			/**
			 * @param array<string, string> $vault
			 */
			public function __construct(private array &$vault, private string $sessionUid) {
			}

			public function get(string $uuid, string $scope = 'personal'): ?string {
				return $this->vault[($scope === 'organisation' ? '' : $this->sessionUid) . '|' . $uuid] ?? null;
			}

			public function put(string $uuid, #[\SensitiveParameter] string $secret, string $scope = 'personal'): void {
				$this->vault[($scope === 'organisation' ? '' : $this->sessionUid) . '|' . $uuid] = $secret;
			}

			public function delete(string $uuid, string $scope = 'personal'): void {
				unset($this->vault[($scope === 'organisation' ? '' : $this->sessionUid) . '|' . $uuid]);
			}

			public function getForOwner(string $uuid, string $ownerUid): ?string {
				return $this->vault[$ownerUid . '|' . $uuid] ?? null;
			}

			public function getFieldsForOwner(string $uuid, string $ownerUid): ?array {
				return null;
			}

			public function putForOwner(string $uuid, #[\SensitiveParameter] string $secret, string $ownerUid): void {
				$this->vault[$ownerUid . '|' . $uuid] = $secret;
			}
		};
	}

	/**
	 * A broker over one credential `cred-1` owned by `alice`.
	 *
	 * @param string               $sessionUid The signed-in user, '' for none.
	 * @param array<string, mixed> $credData   The credential's data.
	 * @param array<string, mixed> $provider   The catalogue entry.
	 *
	 * @return CredentialBrokerService
	 */
	private function broker(string $sessionUid, array $credData, array $provider): CredentialBrokerService {
		$session = $this->createMock(IUserSession::class);
		if ($sessionUid !== '') {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
			$session->method('getUser')->willReturn($user);
		}

		$entity = new ObjectEntity();
		$entity->setUuid('cred-1');
		$entity->setOwner('alice');
		$entity->setObject($credData + ['owner' => 'alice']);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn($entity);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn($provider);

		$store       = $this->store(sessionUid: $sessionUid);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('isAvailable')->willReturn(false);

		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(userSession: $session, organisationService: $this->createMock(OrganisationService::class)),
			outbound: new CredentialOutbound(
				clientService: $this->createMock(IClientService::class),
				logger: new NullLogger(),
				tokens: new CredentialTokenSources(
					secretWriter: new InjectableSecretWriter(store: $store, lock: new CredentialLock($cacheFactory, new NullLogger()))
				)
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function injectOnly(): array {
		return ['identifier' => 'passwork', 'inject_only' => true, 'authScheme' => ['header' => 'Authorization', 'template' => 'Bearer {secret}']];
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-rewritten-secret-is-read-back-under-the-same-id
	 */
	public function testARewrittenSecretIsReadBackUnderTheSameId(): void {
		$this->vault = ['alice|cred-1' => 'old-pair'];
		$broker = $this->broker('alice', ['provider' => 'passwork', 'allowedApps' => ['integriq']], self::injectOnly());

		$broker->rewriteInjectable(new InjectableSecretRequest('cred-1', 'integriq'), "  new-pair\n");

		$this->assertSame('new-pair', $broker->resolveInjectable('cred-1', 'integriq'));
		$this->assertSame(['alice|cred-1' => 'new-pair'], $this->vault);
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-personal-secret-rewritten-without-the-owners-session-lands-in-the-owners-vault
	 */
	public function testWithoutASessionTheOwnersVaultIsWritten(): void {
		$this->vault = ['alice|cred-1' => 'old-pair'];
		$broker = $this->broker('', ['provider' => 'passwork', 'allowedApps' => ['integriq']], self::injectOnly());

		$broker->rewriteInjectable(new InjectableSecretRequest('cred-1', 'integriq', 'alice'), 'new-pair');

		$this->assertSame(['alice|cred-1' => 'new-pair'], $this->vault);
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#scenario-an-app-not-on-the-allowed-list-cannot-rewrite
	 */
	public function testAnAppNotOnTheAllowedListCannotRewrite(): void {
		$this->vault = ['alice|cred-1' => 'old-pair'];
		$broker = $this->broker('alice', ['provider' => 'passwork', 'allowedApps' => ['integriq']], self::injectOnly());

		try {
			$broker->rewriteInjectable(new InjectableSecretRequest('cred-1', 'pipelinq'), 'new-pair');
			$this->fail('pipelinq rewrote a secret it is not allowed to use');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame(['alice|cred-1' => 'old-pair'], $this->vault);
		}
	}

	/**
	 * A proxy credential and a token set are not rewritten this way.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-token-set-is-not-rewritten-this-way
	 */
	public function testOnlyAPlainInjectOnlySecretIsRewritten(): void {
		$this->vault = ['alice|cred-1' => 'old'];
		$proxy = ['identifier' => 'github', 'baseUrl' => 'https://api.github.com', 'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'], 'allowRules' => []];
		$tokenSet = self::injectOnly() + ['kind' => 'oauth2-token-set'];

		$refused = 0;
		foreach ([$proxy, $tokenSet] as $provider) {
			try {
				$this->broker('alice', ['provider' => 'x', 'allowedApps' => ['integriq']], $provider)
					->rewriteInjectable(new InjectableSecretRequest('cred-1', 'integriq'), 'new');
			} catch (CredentialAccessDeniedException) {
				$refused++;
			}
		}

		$this->assertSame(2, $refused);
		$this->assertSame(['alice|cred-1' => 'old'], $this->vault);
	}

	/**
	 * An empty secret is refused, never stored.
	 */
	public function testAnEmptySecretIsRefused(): void {
		$this->vault = ['alice|cred-1' => 'old'];
		$broker = $this->broker('alice', ['provider' => 'passwork', 'allowedApps' => ['integriq']], self::injectOnly());

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->rewriteInjectable(new InjectableSecretRequest('cred-1', 'integriq'), " \n");
	}

	/**
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-concurrent-rewrite-loses-the-lock-and-re-reads
	 */
	public function testAConcurrentRewriteLosesTheLock(): void {
		$lock = $this->createMock(CredentialLock::class);
		$lock->method('acquire')->willReturn(false);
		$lock->expects($this->never())->method('release');
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('put');

		$this->expectException(CredentialAccessDeniedException::class);
		(new InjectableSecretWriter(store: $store, lock: $lock))->write('cred-1', 'new', 'personal', 'alice');
	}
}
