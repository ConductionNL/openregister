<?php

/**
 * GitHub App installation tokens (openregister#2281): the stored App key document
 * resolves to a one-hour, narrowed installation token, never to the key.
 *
 * Real minter with a real RSA key; the HTTP client and cache are doubles. The
 * broker half runs the real CredentialBrokerService over doubled stores.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Service\Credential\GitHubAppInstallationTokens;
use OCA\OpenRegister\Service\Credential\GitHubAppJwt;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(GitHubAppInstallationTokens::class)]
#[CoversClass(CredentialBrokerService::class)]
#[UsesClass(GitHubAppJwt::class)]
#[UsesClass(CredentialOutbound::class)]
#[UsesClass(CredentialSources::class)]
#[UsesClass(CredentialTokenSources::class)]
#[UsesClass(CredentialPrincipals::class)]
#[UsesClass(InjectableSecretRequest::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectFindOptions::class)]
#[UsesClass(ObjectFindTarget::class)]
#[UsesClass(CauseFrame::class)]
#[UsesClass(WriteCause::class)]
#[UsesClass(CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\GitHubAppCredentialDocument::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWrites::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
class GitHubAppInstallationTokensTest extends TestCase {

	private const NOW = 1796770000;

	private const TOKEN = 'ghs_installation-token';

	/**
	 * The PEM private key and its public half, generated once per test class.
	 *
	 * @var array{0: string, 1: string}|null
	 */
	private static ?array $keyPair = null;

	/**
	 * Every POST the HTTP double saw: [url, options].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $posts = [];

	/**
	 * The cache double's storage.
	 *
	 * @var array<string, mixed>
	 */
	private array $cached = [];

	/**
	 * What GitHub answers: a body, or null to throw.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $answer = ['token' => self::TOKEN, 'expires_at' => '2026-12-09T00:00:00Z'];

	/**
	 * A raw response body that replaces the encoded answer, when set.
	 *
	 * @var string|null
	 */
	private ?string $rawBody = null;

	/**
	 * A fresh RSA key pair (2048 bits).
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function keyPair(): array {
		if (self::$keyPair === null) {
			$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
			openssl_pkey_export($key, $pem);
			self::$keyPair = [$pem, (string)openssl_pkey_get_details($key)['key']];
		}

		return self::$keyPair;
	}//end keyPair()

	/**
	 * A valid stored document, with overrides.
	 *
	 * @param array<string, mixed> $overrides Fields to replace; a null value removes the field.
	 *
	 * @return string
	 */
	private function document(array $overrides = []): string {
		$doc = [
			'appId'          => '123456',
			'installationId' => '7890',
			'privateKey'     => self::keyPair()[0],
			'repositories'   => ['hydra'],
			'permissions'    => ['contents' => 'write'],
		];
		foreach ($overrides as $key => $value) {
			if ($value === null) {
				unset($doc[$key]);
				continue;
			}

			$doc[$key] = $value;
		}

		return (string)json_encode($doc);
	}//end document()

	/**
	 * An HTTP client double that records POSTs and answers $this->answer.
	 *
	 * @return IClientService
	 */
	private function clients(): IClientService {
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options): IResponse {
				$this->posts[] = [$url, $options];
				if ($this->answer === null) {
					throw new RuntimeException('Client error: 401 Bad credentials');
				}

				$response = $this->createMock(IResponse::class);
				$response->method('getBody')->willReturn($this->rawBody ?? (string)json_encode($this->answer));
				return $response;
			}
		);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);
		return $service;
	}//end clients()

	/**
	 * The minter over the doubles.
	 *
	 * @return GitHubAppInstallationTokens
	 */
	private function minter(): GitHubAppInstallationTokens {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->cached[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->cached[$key] = $value;
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createLocal')->willReturn($cache);
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getTime')->willReturn(self::NOW);

		return new GitHubAppInstallationTokens(
			clientService: $this->clients(),
			cacheFactory: $factory,
			timeFactory: $clock,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end minter()

	/**
	 * Decode one base64url JWT part.
	 *
	 * @param string $part The encoded part.
	 *
	 * @return string
	 */
	private static function unUrl(string $part): string {
		return (string)base64_decode(strtr($part, '-_', '+/'));
	}//end unUrl()

	/**
	 * The mint posts a signed App JWT and the narrowing, and answers the installation token.
	 *
	 * @return void
	 */
	public function testMintSendsASignedJwtAndTheNarrowingAndAnswersTheToken(): void {
		$token = $this->minter()->tokenFor(document: $this->document(), credentialId: 'cred-1');

		$this->assertSame(self::TOKEN, $token);
		$this->assertCount(1, $this->posts);
		[$url, $options] = $this->posts[0];
		$this->assertSame('https://api.github.com/app/installations/7890/access_tokens', $url);
		$this->assertSame(['repositories' => ['hydra'], 'permissions' => ['contents' => 'write']], $options['json']);

		$jwt = substr((string)$options['headers']['Authorization'], strlen('Bearer '));
		[$header, $payload, $signature] = explode('.', $jwt);
		$this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode(self::unUrl($header), true));
		$claims = json_decode(self::unUrl($payload), true);
		$this->assertSame('123456', $claims['iss']);
		$this->assertLessThanOrEqual(self::NOW, $claims['iat']);
		$this->assertLessThanOrEqual(600, $claims['exp'] - $claims['iat']);
		$this->assertSame(
			1,
			openssl_verify($header . '.' . $payload, self::unUrl($signature), self::keyPair()[1], OPENSSL_ALGO_SHA256)
		);
		$this->assertStringNotContainsString('PRIVATE KEY', json_encode($options));
	}//end testMintSendsASignedJwtAndTheNarrowingAndAnswersTheToken()

	/**
	 * A token with time left is reused; GitHub is called once.
	 *
	 * @return void
	 */
	public function testATokenWithTimeLeftIsReused(): void {
		$minter = $this->minter();
		$minter->tokenFor(document: $this->document(), credentialId: 'cred-1');
		$this->assertSame(self::TOKEN, $minter->tokenFor(document: $this->document(), credentialId: 'cred-1'));
		$this->assertCount(1, $this->posts);
	}//end testATokenWithTimeLeftIsReused()

	/**
	 * A token about to expire is not reused.
	 *
	 * @return void
	 */
	public function testATokenAboutToExpireIsMintedAgain(): void {
		$this->answer = ['token' => self::TOKEN, 'expires_at' => gmdate('c', self::NOW + 200)];
		$minter = $this->minter();
		$minter->tokenFor(document: $this->document(), credentialId: 'cred-1');
		$minter->tokenFor(document: $this->document(), credentialId: 'cred-1');
		$this->assertCount(2, $this->posts);
	}//end testATokenAboutToExpireIsMintedAgain()

	/**
	 * A cached token that has slid inside the reuse margin since it was stored is not handed out.
	 *
	 * @return void
	 */
	public function testACachedTokenInsideTheReuseMarginIsMintedAgain(): void {
		$document = $this->document();
		$key      = 'gh-app-' . hash('sha256', "cred-1\0" . $document);
		$this->cached[$key] = ['token' => 'ghs_stale', 'expires' => self::NOW + 300];

		$this->assertSame(self::TOKEN, $this->minter()->tokenFor(document: $document, credentialId: 'cred-1'));
		$this->assertCount(1, $this->posts);

		$this->cached[$key] = ['token' => 'ghs_fresh', 'expires' => self::NOW + 301];
		$this->assertSame('ghs_fresh', $this->minter()->tokenFor(document: $document, credentialId: 'cred-1'));
		$this->assertCount(1, $this->posts);
	}//end testACachedTokenInsideTheReuseMarginIsMintedAgain()

	/**
	 * Documents that would mint an un-narrowed or unsafe token.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedDocuments(): array {
		return [
			'no repositories'       => [['repositories' => null]],
			'empty repositories'    => [['repositories' => []]],
			'owner/repo name'       => [['repositories' => ['ConductionNL/hydra']]],
			'no permissions'        => [['permissions' => null]],
			'empty permissions'     => [['permissions' => []]],
			'permissions as a list' => [['permissions' => ['contents']]],
			'workflows permission'  => [['permissions' => ['contents' => 'write', 'workflows' => 'write']]],
			'admin level'           => [['permissions' => ['contents' => 'admin']]],
			'no app id'             => [['appId' => null]],
			'installation not a number' => [['installationId' => '../users']],
			'no private key'        => [['privateKey' => 'not a key']],
			'unreadable key'        => [['privateKey' => "-----BEGIN PRIVATE KEY-----\nbroken\n-----END PRIVATE KEY-----"]],
			'app id with a slash'   => [['appId' => '12/34']],
			'repository not a string' => [['repositories' => [42]]],
			'permission name casing' => [['permissions' => ['Contents' => 'read']]],
		];
	}//end refusedDocuments()

	/**
	 * A document that would mint an un-narrowed or unsafe token is refused before GitHub is called.
	 *
	 * @param array<string, mixed> $overrides The broken fields.
	 *
	 * @return void
	 */
	#[DataProvider('refusedDocuments')]
	public function testAnUnsafeDocumentIsRefusedWithoutCallingGitHub(array $overrides): void {
		try {
			$this->minter()->tokenFor(document: $this->document($overrides), credentialId: 'cred-1');
			$this->fail('expected a refusal');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame([], $this->posts);
		}
	}//end testAnUnsafeDocumentIsRefusedWithoutCallingGitHub()

	/**
	 * The parsed document trims the ids and keeps each repository once, in order.
	 *
	 * @return void
	 */
	public function testParseTrimsIdsAndKeepsEachRepositoryOnce(): void {
		$parsed = $this->minter()->parse(
			document: $this->document(['appId' => ' 123456 ', 'repositories' => ['hydra', 'nc', 'hydra'], 'permissions' => ['contents' => 'read', 'issues' => 'write']]),
			credentialId: 'cred-1'
		);

		$this->assertSame('123456', $parsed['appId']);
		$this->assertSame('7890', $parsed['installationId']);
		$this->assertSame(['hydra', 'nc'], $parsed['repositories']);
		$this->assertSame(['contents' => 'read', 'issues' => 'write'], $parsed['permissions']);
	}//end testParseTrimsIdsAndKeepsEachRepositoryOnce()

	/**
	 * A document that is not JSON is refused.
	 *
	 * @return void
	 */
	public function testANonJsonDocumentIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->minter()->tokenFor(document: 'ghp_a-plain-pat', credentialId: 'cred-1');
	}//end testANonJsonDocumentIsRefused()

	/**
	 * GitHub refusing the mint, or answering without a token, is an upstream error.
	 *
	 * @return void
	 */
	public function testAFailedMintIsAnUpstreamError(): void {
		$this->answer = null;
		try {
			$this->minter()->tokenFor(document: $this->document(), credentialId: 'cred-1');
			$this->fail('expected an upstream error');
		} catch (CredentialUpstreamException) {
			$this->assertSame([], $this->cached);
		}

		$this->answer = ['message' => 'Bad credentials'];
		$this->expectException(CredentialUpstreamException::class);
		$this->minter()->tokenFor(document: $this->document(), credentialId: 'cred-1');
	}//end testAFailedMintIsAnUpstreamError()

	/**
	 * A token answered without an expiry is kept for an hour from now.
	 *
	 * @return void
	 */
	public function testATokenWithoutExpiryIsKeptForAnHour(): void {
		$this->answer = ['token' => self::TOKEN];

		$this->assertSame(self::TOKEN, $this->minter()->tokenFor(document: $this->document(), credentialId: 'cred-1'));
		$this->assertSame([['token' => self::TOKEN, 'expires' => self::NOW + 3600]], array_values($this->cached));
	}//end testATokenWithoutExpiryIsKeptForAnHour()

	/**
	 * An answer that is no JSON object carries no token: an upstream error, nothing cached.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNoObjectIsAnUpstreamError(): void {
		$this->rawBody = '"ghs_not-in-an-object"';

		try {
			$this->minter()->tokenFor(document: $this->document(), credentialId: 'cred-1');
			$this->fail('expected an upstream error');
		} catch (CredentialUpstreamException) {
			$this->assertSame([], $this->cached);
		}
	}//end testAnAnswerThatIsNoObjectIsAnUpstreamError()

	/**
	 * The broker over one github-app credential owned by alice and allowed for hermiq.
	 *
	 * @param bool $withMinter Whether CredentialOutbound carries the minter.
	 *
	 * @return CredentialBrokerService
	 */
	private function broker(bool $withMinter = true): CredentialBrokerService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static function (string|int $id): ?ObjectEntity {
				if ((string)$id !== 'cred-app') {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid('cred-app');
				$entity->setOwner('alice');
				$entity->setObject(['name' => 'Hydra pusher', 'provider' => 'github-app', 'owner' => 'alice', 'allowedApps' => ['hermiq']]);
				return $entity;
			}
		);

		$document = $this->document();
		$store    = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn($document);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturnCallback(
			static fn (string $id): ?array => $id === 'github-app' ? [
				'identifier'  => 'github-app',
				'kind'        => 'github-app-installation',
				'inject_only' => true,
				'authScheme'  => ['header' => 'Authorization', 'template' => 'token {secret}'],
			] : null
		);

		$logger = $this->createMock(LoggerInterface::class);
		return new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue),
			principals: new CredentialPrincipals(userSession: $session, organisationService: $this->createMock(OrganisationService::class)),
			outbound: new CredentialOutbound(
				clientService: $this->clients(),
				logger: $logger,
				tokens: new CredentialTokenSources(
					githubAppTokens: $withMinter === true ? $this->minter() : null
				)
			)
		);
	}//end broker()

	/**
	 * resolveInjectable() and resolveInjectableFields() answer the minted token, never the key document.
	 *
	 * @return void
	 */
	public function testTheBrokerHandsOutTheTokenNeverTheKey(): void {
		$broker = $this->broker();
		$this->assertSame(self::TOKEN, $broker->resolveInjectable(credentialId: 'cred-app', appId: 'hermiq'));

		$fields = $broker->resolveInjectableFields(new InjectableSecretRequest('cred-app', 'hermiq'));
		$this->assertSame(['key' => ['value' => self::TOKEN, 'secret' => true]], $fields);
	}//end testTheBrokerHandsOutTheTokenNeverTheKey()

	/**
	 * An app the credential does not allow gets nothing, and GitHub is not called.
	 *
	 * @return void
	 */
	public function testAnAppNotAllowedIsRefusedBeforeAnyMint(): void {
		try {
			$this->broker()->resolveInjectable(credentialId: 'cred-app', appId: 'someapp');
			$this->fail('expected a refusal');
		} catch (CredentialAccessDeniedException) {
			$this->assertSame([], $this->posts);
		}
	}//end testAnAppNotAllowedIsRefusedBeforeAnyMint()

	/**
	 * Without the minter the kind fails closed instead of handing out the key document.
	 *
	 * @return void
	 */
	public function testWithoutTheMinterTheKindFailsClosed(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->broker(withMinter: false)->resolveInjectable(credentialId: 'cred-app', appId: 'hermiq');
	}//end testWithoutTheMinterTheKindFailsClosed()
}//end class
