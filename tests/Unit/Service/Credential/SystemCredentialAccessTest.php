<?php

/**
 * Tests for SystemCredentialAccess: webhook verification and background resolves inside a system operation.
 *
 * Runs the real CredentialBrokerService behind it, so the allowed-app, inject-only and
 * proxy-credential guards are the broker's own.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\Credential\SystemCallerCheck;
use OCA\OpenRegister\Service\Credential\SystemCredentialAccess;
use OCA\OpenRegister\Service\Credential\SystemCredentialChecks;
use OCA\OpenRegister\Service\Credential\SystemCredentialRecords;
use OCA\OpenRegister\Service\Credential\SystemCredentialUse;
use OCA\OpenRegister\Service\Credential\SystemOperationCredentials;
use OCA\OpenRegister\Service\Credential\WebhookDelivery;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

class SystemCredentialAccessTest extends TestCase {
	private const WEBHOOK = '11111111-1111-1111-1111-111111111111';
	private const OTHER   = '22222222-2222-2222-2222-222222222222';
	private const PROXY   = '33333333-3333-3333-3333-333333333333';
	private const TEMPO   = '44444444-4444-4444-4444-444444444444';
	private const APP_DOC = '55555555-5555-5555-5555-555555555555';
	private const SECRET  = 'whsec-not-a-real-secret-4711';
	private const BODY    = '{"action":"opened","id":42}';

	/**
	 * Every log line written by the broker and the access class, message and context.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/** (a) A delivery signed with the bound secret is verified, per scheme. */
	public function testSignedDeliveryIsVerified(): void {
		$access = $this->access(active: true);
		$github = ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];
		$jira   = ['x-hub-signature' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];

		$this->assertTrue($this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $github));
		$this->assertTrue($this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_JIRA, self::BODY, $jira));
	}//end testSignedDeliveryIsVerified()

	/** (a) Tempo signs body + timestamp, and the credential may hold several shared secrets. */
	public function testTempoDeliveryIsVerifiedAgainstAnyOfItsSharedSecrets(): void {
		$headers = [
			'Tempo-Timestamp' => '1766260000',
			'Tempo-Signature' => hash_hmac('sha256', self::BODY . '1766260000', 'tempo-second'),
		];

		$this->assertTrue($this->verify($this->access(active: true), self::TEMPO, 'integriq', WebhookDelivery::SCHEME_TEMPO, self::BODY, $headers));
		unset($headers['Tempo-Timestamp']);
		$this->assertFalse($this->verify($this->access(active: true), self::TEMPO, 'integriq', WebhookDelivery::SCHEME_TEMPO, self::BODY, $headers));
	}//end testTempoDeliveryIsVerifiedAgainstAnyOfItsSharedSecrets()

	/** (a) A wrong, missing or other-scheme signature is refused. */
	public function testWrongSignatureIsRefused(): void {
		$access = $this->access(active: true);

		$this->assertFalse($this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, 'guessed')]));
		$this->assertFalse($this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY . ' ', ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)]));
		$this->assertFalse($this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, []));
		$this->assertFalse($this->verify($access, self::WEBHOOK, 'integriq', 'md5', self::BODY, ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)]));
	}//end testWrongSignatureIsRefused()

	/** (a) Another credential (not allowed for the app) and a proxy credential are refused. */
	public function testAnotherCredentialRefIsRefused(): void {
		$access  = $this->access(active: true);
		$headers = ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];

		$this->assertFalse($this->verify($access, self::OTHER, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $headers));
		$this->assertFalse($this->verify($access, self::PROXY, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $headers));
		$this->assertFalse($this->verify($access, '99999999-9999-9999-9999-999999999999', 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $headers));
	}//end testAnotherCredentialRefIsRefused()

	/** (a) Outside a system operation, or with a session, nothing is resolved. */
	public function testWebhookOutsideSystemOperationOrWithSessionIsRefused(): void {
		$headers = ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];

		$this->assertFalse($this->verify($this->access(active: false), self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $headers));
		$this->assertFalse($this->verify($this->access(active: true, sessionUid: 'alice'), self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $headers));
	}//end testWebhookOutsideSystemOperationOrWithSessionIsRefused()

	/** (a) The secret never appears in a log line, valid or not. */
	public function testSecretNeverAppearsInALog(): void {
		$access = $this->access(active: true);
		$this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)]);
		$this->verify($access, self::WEBHOOK, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, ['X-Hub-Signature-256' => 'sha256=00']);
		$this->verify($access, self::OTHER, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, []);

		$this->assertNotEmpty($this->logged);
		foreach ($this->logged as $line) {
			$this->assertStringNotContainsString(self::SECRET, $line);
		}
	}//end testSecretNeverAppearsInALog()

	/** (b) A background job of the allowed app resolves the owner's inject-only secret, and it is audited. */
	public function testBackgroundResolveWorksForTheAllowedAppAndIsAudited(): void {
		$this->assertSame(self::SECRET, $this->access(active: true)->resolveForBackgroundJob(new SystemCredentialUse(self::WEBHOOK, 'integriq')));

		$audit = array_values(array_filter($this->logged, static fn (string $line): bool => str_contains($line, 'system-operation credential use')));
		$this->assertCount(1, $audit);
		$this->assertStringContainsString(self::WEBHOOK, $audit[0]);
		$this->assertStringContainsString('background-job', $audit[0]);
		$this->assertStringContainsString('integriq', $audit[0]);
		$this->assertStringContainsString('resolved', $audit[0]);
		$this->assertStringNotContainsString(self::SECRET, $audit[0]);
	}//end testBackgroundResolveWorksForTheAllowedAppAndIsAudited()

	/** (b) A proxy credential answers null, as resolveInjectable() does. */
	public function testBackgroundResolveOfAProxyCredentialAnswersNull(): void {
		$this->assertNull($this->access(active: true)->resolveForBackgroundJob(new SystemCredentialUse(self::PROXY, 'integriq')));
	}//end testBackgroundResolveOfAProxyCredentialAnswersNull()

	/** (b) Another app is refused, and the refusal is audited. */
	public function testBackgroundResolveIsRefusedForAnotherApp(): void {
		$access = $this->access(active: true);
		try {
			$access->resolveForBackgroundJob(new SystemCredentialUse(self::WEBHOOK, 'spectr'));
			$this->fail('another app must be refused');
		} catch (CredentialAccessDeniedException) {
			$this->assertNotEmpty(array_filter($this->logged, static fn (string $line): bool => str_contains($line, 'refused')));
		}
	}//end testBackgroundResolveIsRefusedForAnotherApp()

	/** (b) Outside a system operation the resolve is refused before any lookup. */
	public function testBackgroundResolveIsRefusedOutsideASystemOperation(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->access(active: false, lookups: false)->resolveForBackgroundJob(new SystemCredentialUse(self::WEBHOOK, 'integriq'));
	}//end testBackgroundResolveIsRefusedOutsideASystemOperation()

	/** (b) With a session present this path is refused; the session path is the broker's own. */
	public function testBackgroundResolveIsRefusedWithASession(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->access(active: true, sessionUid: 'alice', lookups: false)->resolveForBackgroundJob(new SystemCredentialUse(self::WEBHOOK, 'integriq'));
	}//end testBackgroundResolveIsRefusedWithASession()

	/** (a) A GitHub App connection document is checked against its `webhookSecret` member, not the whole document. */
	public function testGithubAppDocumentIsCheckedAgainstItsWebhookSecret(): void {
		$headers = ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];

		$this->assertTrue($this->verify($this->access(active: true), self::APP_DOC, 'integriq', WebhookDelivery::SCHEME_GITHUB, self::BODY, $headers));
		$this->assertStringNotContainsString('PEM-KEY-MATERIAL', implode("\n", $this->logged));
		$this->assertStringNotContainsString(self::SECRET, implode("\n", $this->logged));
	}//end testGithubAppDocumentIsCheckedAgainstItsWebhookSecret()

	/** The scalar entry point takes the short scheme names and records the caller's purpose. */
	public function testScalarEntryPointVerifiesAndResolves(): void {
		$facade = new SystemOperationCredentials(access: $this->access(active: true));
		$github = ['x-hub-signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];
		$jira   = ['X-Hub-Signature' => 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET)];
		$tempo  = ['Tempo-Timestamp' => '1766260000', 'Tempo-Signature' => hash_hmac('sha256', self::BODY . '1766260000', 'tempo-first')];

		$this->assertTrue($facade->verifyWebhookSignature(self::WEBHOOK, 'integriq', 'github', self::BODY, $github));
		$this->assertTrue($facade->verifyWebhookSignature(self::WEBHOOK, 'integriq', 'jira', self::BODY, $jira));
		$this->assertTrue($facade->verifyWebhookSignature(self::TEMPO, 'integriq', 'tempo', self::BODY, $tempo));
		$this->assertFalse($facade->verifyWebhookSignature(self::WEBHOOK, 'spectr', 'github', self::BODY, $github));
		$this->assertSame(self::SECRET, $facade->resolveForSystemOperation(self::WEBHOOK, 'integriq', 'issue-tracker-poll'));
		$this->assertStringContainsString('issue-tracker-poll', implode("\n", $this->logged));

		$this->expectException(CredentialAccessDeniedException::class);
		$facade->resolveForSystemOperation(self::OTHER, 'integriq', 'issue-tracker-poll');
	}//end testScalarEntryPointVerifiesAndResolves()

	/**
	 * Verify a delivery through the new value objects.
	 *
	 * @param SystemCredentialAccess $access       The access under test.
	 * @param string                 $credentialId The credential id.
	 * @param string                 $appId        The calling app.
	 * @param string                 $scheme       The scheme.
	 * @param string                 $body         The raw body.
	 * @param array<string, string>  $headers      The headers.
	 *
	 * @return bool
	 */
	private function verify(SystemCredentialAccess $access, string $credentialId, string $appId, string $scheme, string $body, array $headers): bool {
		return $access->verifyWebhookSignature(
			use: new SystemCredentialUse(credentialId: $credentialId, appId: $appId),
			delivery: (new WebhookDelivery(scheme: $scheme, payload: $body))->withHeaders(headers: $headers)
		);
	}//end verify()

	/**
	 * Keep one log line (called by the test logger).
	 *
	 * @param string $line The message and its context.
	 *
	 * @return void
	 */
	public function record(string $line): void {
		$this->logged[] = $line;
	}//end record()

	/**
	 * Build the access class over a real broker.
	 *
	 * @param bool        $active     Whether a system operation is running.
	 * @param string|null $sessionUid The session user, if any.
	 * @param bool        $lookups    False to assert no credential is ever looked up.
	 *
	 * @return SystemCredentialAccess
	 */
	private function access(bool $active, ?string $sessionUid = null, bool $lookups = true): SystemCredentialAccess {
		$this->logged = [];
		$logger       = new class($this) extends AbstractLogger {
			public function __construct(private readonly SystemCredentialAccessTest $test) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->test->record($message . ' ' . json_encode($context));
			}
		};

		$credentials = [
			self::WEBHOOK => ['provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['integriq']],
			self::TEMPO   => ['provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['integriq']],
			self::APP_DOC => ['provider' => 'generic-apikey', 'owner' => 'alice', 'allowedApps' => ['integriq']],
			self::OTHER   => ['provider' => 'generic-apikey', 'owner' => 'bob', 'allowedApps' => ['spectr']],
			self::PROXY   => ['provider' => 'doffin', 'owner' => 'alice', 'allowedApps' => ['integriq']],
		];

		$objects = $this->createMock(ObjectService::class);
		if ($lookups === false) {
			$objects->expects($this->never())->method('find');
		}

		$objects->method('find')->willReturnCallback(
			static function (...$args) use ($credentials): ObjectEntity {
				$id = (string)($args['id'] ?? $args[0]);
				if (isset($credentials[$id]) === false) {
					throw new RuntimeException('not found');
				}

				$entity = new ObjectEntity();
				$entity->setUuid($id);
				$entity->setOwner($credentials[$id]['owner']);
				$entity->setObject(['name' => 'test'] + $credentials[$id]);
				return $entity;
			}
		);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturnCallback(
			static fn (string $id): string => match ($id) {
				self::TEMPO => json_encode(['a' => 'tempo-first', 'b' => 'tempo-second']),
				self::APP_DOC => json_encode(['appId' => '1', 'privateKeyPem' => 'PEM-KEY-MATERIAL', 'webhookSecret' => self::SECRET]),
				default => self::SECRET,
			}
		);

		$user = null;
		if ($sessionUid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($sessionUid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$scope = $this->createMock(SystemOperationContextInterface::class);
		$scope->method('isActive')->willReturn($active);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->with('openregister')->willReturn(dirname(__DIR__, 4));

		$broker = new CredentialBrokerService(
			sources: new CredentialSources(
				objectService: $objects,
				credentialStore: $store,
				catalogue: new ProviderCatalogue($appManager, $logger)
			),
			principals: new CredentialPrincipals(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class)
			),
			outbound: new CredentialOutbound(
				clientService: $this->createMock(IClientService::class),
				logger: $logger
			)
		);

		return new SystemCredentialAccess(
			broker: $broker,
			checks: new SystemCredentialChecks(
				caller: new SystemCallerCheck(systemScope: $scope, userSession: $session),
				records: new SystemCredentialRecords(objects: $objects, logger: $logger)
			)
		);
	}//end access()
}//end class
