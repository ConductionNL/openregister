<?php

/**
 * SystemOperationCredentialsTest — the sessionless webhook check and background resolve.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\Credential\SystemOperationAdmission;
use OCA\OpenRegister\Service\Credential\SystemOperationCredentials;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\Http\Client\IClientService;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * @covers \OCA\OpenRegister\Service\Credential\SystemOperationCredentials
 * @covers \OCA\OpenRegister\Service\Credential\SystemOperationAdmission
 * @covers \OCA\OpenRegister\Service\Credential\WebhookSignatureSchemes
 * @covers \OCA\OpenRegister\Service\Credential\WebhookDelivery
 * @covers \OCA\OpenRegister\Service\Credential\SystemOperationAudit
 * @covers \OCA\OpenRegister\Service\Credential\SystemOperationRefusal
 */
class SystemOperationCredentialsTest extends TestCase {
	private const SECRET = 'whsec_do-not-leak-7f3a';

	/** @var list<array{level: string, message: string, context: array<string, mixed>}> Every log line written. */
	private array $log = [];

	/** @var boolean|null Whether the system scope reports active; null reads the real SystemOperationContext. */
	private ?bool $inSystemOperation = true;

	/** @var IUser|null The session user, if any. */
	private ?IUser $sessionUser = null;

	/**
	 * A service over a real broker, with the credential and its secret faked.
	 *
	 * @param array<string, mixed> $credential The credential's data.
	 * @param string               $owner      The credential's owner.
	 * @param string|null          $secret     The stored secret.
	 * @param bool                 $ownerEnabled Whether the owner account is enabled.
	 *
	 * @return SystemOperationCredentials
	 */
	private function service(
		array $credential = ['provider' => 'generic-apikey', 'allowedApps' => ['integriq']],
		string $owner = 'admin',
		?string $secret = self::SECRET,
		bool $ownerEnabled = true
	): SystemOperationCredentials {
		$entity = new ObjectEntity();
		$entity->setOwner($owner);
		$entity->setObject($credential);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static fn (int|string $id): ?ObjectEntity => $id === 'cred-1' ? $entity : null
		);

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturnCallback(
			static fn (string $id): ?array => match ($id) {
				'generic-apikey' => ['identifier' => 'generic-apikey', 'inject_only' => true],
				'github' => ['identifier' => 'github', 'baseUrl' => 'https://api.github.com', 'allowRules' => []],
				default => null,
			}
		);

		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn($secret);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->sessionUser);

		$ownerUser = $this->createMock(IUser::class);
		$ownerUser->method('getUID')->willReturn($owner);
		$ownerUser->method('isEnabled')->willReturn($ownerEnabled);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === $owner ? $ownerUser : null);

		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('hasAccessToOrganisation')->willReturn(false);
		$organisations->method('isMemberOfOrganisation')->willReturn(false);

		$logger     = $this->recordingLogger();
		$principals = new CredentialPrincipals(userSession: $session, organisationService: $organisations, userManager: $users);
		$broker = new CredentialBrokerService(
			sources: new CredentialSources(objectService: $objects, credentialStore: $store, catalogue: $catalogue),
			principals: $principals,
			outbound: new CredentialOutbound(clientService: $this->createMock(IClientService::class), logger: $logger)
		);

		$inSystemOperation = fn (): ?bool => $this->inSystemOperation;
		$admission = new class($objects, $principals, $inSystemOperation) extends SystemOperationAdmission {
			/**
			 * @param \Closure(): ?bool $scope The test's scope flag; null reads the real system-operation scope.
			 */
			public function __construct(ObjectService $objects, CredentialPrincipals $principals, private \Closure $scope) {
				parent::__construct(objects: $objects, principals: $principals);
			}

			#[\Override]
			protected function isSystemOperation(): bool {
				return ($this->scope)() ?? parent::isSystemOperation();
			}
		};

		return new SystemOperationCredentials(
			broker: $broker,
			admission: $admission,
			logger: $logger
		);
	}//end service()

	/**
	 * A logger that keeps every line, at every level.
	 *
	 * @return AbstractLogger
	 */
	private function recordingLogger(): AbstractLogger {
		$log = &$this->log;
		return new class($log) extends AbstractLogger {
			/**
			 * @param array<int, mixed> $log The shared log.
			 */
			public function __construct(private array &$log) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|Stringable    $message The message.
			 * @param array<string, mixed> $context The context.
			 */
			#[\Override]
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->log[] = ['level' => (string)$level, 'message' => (string)$message, 'context' => $context];
			}
		};
	}//end recordingLogger()

	/**
	 * The audit lines written so far.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function auditLines(): array {
		$lines = array_filter($this->log, static fn (array $line): bool => $line['message'] === '[CredentialBroker] system-operation credential use');
		return array_values(array_map(static fn (array $line): array => $line['context'], $lines));
	}//end auditLines()

	/**
	 * Fail when the secret appears anywhere in the log.
	 *
	 * @return void
	 */
	private function assertSecretNotLogged(): void {
		$this->assertStringNotContainsString(self::SECRET, json_encode($this->log, JSON_THROW_ON_ERROR));
	}//end assertSecretNotLogged()

	/**
	 * A GitHub-style signature header over a body.
	 *
	 * @param string $body The raw body.
	 * @param string $key  The key.
	 *
	 * @return string
	 */
	private static function hubSignature(string $body, string $key = self::SECRET): string {
		return 'sha256=' . hash_hmac('sha256', $body, $key);
	}//end hubSignature()

	public function testSignedGithubDeliveryIsVerifiedAndAudited(): void {
		$body = '{"action":"opened"}';
		$ok = $this->service()->verifyWebhookSignature(
			credentialId: 'cred-1',
			appId: 'integriq',
			scheme: 'github',
			payload: $body,
			headers: ['X-Hub-Signature-256' => self::hubSignature(body: $body)]
		);

		$this->assertTrue($ok);
		$this->assertSame(
			[[
				'credential' => 'cred-1',
				'purpose' => 'webhook-signature:github',
				'app' => 'integriq',
				'actingIdentity' => 'admin',
				'result' => 'verified',
				'reason' => '',
			]],
			$this->auditLines()
		);
		$this->assertSecretNotLogged();
	}

	public function testWrongSignatureIsRefusedWithoutLeakingTheSecret(): void {
		$body = '{"action":"opened"}';
		$ok = $this->service()->verifyWebhookSignature(
			credentialId: 'cred-1',
			appId: 'integriq',
			scheme: 'github',
			payload: $body,
			headers: ['x-hub-signature-256' => self::hubSignature(body: $body, key: 'attacker-guess')]
		);

		$this->assertFalse($ok);
		$this->assertSame('signature mismatch', $this->auditLines()[0]['result']);
		$this->assertSecretNotLogged();
	}

	public function testAnotherCredentialRefIsRefused(): void {
		$body = '{}';
		$ok = $this->service()->verifyWebhookSignature(
			credentialId: 'cred-other',
			appId: 'integriq',
			scheme: 'github',
			payload: $body,
			headers: ['X-Hub-Signature-256' => self::hubSignature(body: $body)]
		);

		$this->assertFalse($ok);
		$this->assertSame(['refused', 'credential not found'], [$this->auditLines()[0]['result'], $this->auditLines()[0]['reason']]);
	}

	public function testWebhookCredentialOfAnotherAppIsRefused(): void {
		$body = '{}';
		$ok = $this->service(credential: ['provider' => 'generic-apikey', 'allowedApps' => ['pipelinq']])->verifyWebhookSignature(
			credentialId: 'cred-1',
			appId: 'integriq',
			scheme: 'jira',
			payload: $body,
			headers: ['X-Hub-Signature' => self::hubSignature(body: $body)]
		);

		$this->assertFalse($ok);
		$this->assertSame('app not in allowedApps', $this->auditLines()[0]['reason']);
	}

	public function testJiraDeliveryIsVerified(): void {
		$body = '{"webhookEvent":"jira:issue_updated"}';
		$this->assertTrue(
			$this->service()->verifyWebhookSignature(
				credentialId: 'cred-1',
				appId: 'integriq',
				scheme: 'jira',
				payload: $body,
				headers: ['X-Hub-Signature' => strtoupper(self::hubSignature(body: $body))]
			)
		);
	}

	public function testTempoDeliveryIsVerifiedUnderAnyPerEventSecret(): void {
		$body = '{"worklogId":1}';
		$stored = json_encode(['worklog-created' => 'other-secret', 'worklog-updated' => self::SECRET], JSON_THROW_ON_ERROR);
		$headers = [
			'Tempo-Timestamp' => '1766260000',
			'Tempo-Signature' => hash_hmac('sha256', $body . '1766260000', self::SECRET),
		];

		$this->assertTrue(
			$this->service(secret: $stored)->verifyWebhookSignature(
				credentialId: 'cred-1',
				appId: 'integriq',
				scheme: 'tempo',
				payload: $body,
				headers: $headers
			)
		);
	}

	public function testGithubAppDocumentUsesItsWebhookSecretMember(): void {
		$body = '{"zen":"ok"}';
		$document = json_encode(['appId' => '1', 'privateKeyPem' => 'PEM', 'webhookSecret' => self::SECRET], JSON_THROW_ON_ERROR);

		$this->assertTrue(
			$this->service(secret: $document)->verifyWebhookSignature(
				credentialId: 'cred-1',
				appId: 'integriq',
				scheme: 'github',
				payload: $body,
				headers: ['X-Hub-Signature-256' => [self::hubSignature(body: $body)]]
			)
		);
		$this->assertStringNotContainsString('PEM', json_encode($this->log, JSON_THROW_ON_ERROR));
	}

	public function testWebhookOutsideASystemOperationIsRefused(): void {
		$this->inSystemOperation = false;
		$body = '{}';

		$this->assertFalse(
			$this->service()->verifyWebhookSignature(
				credentialId: 'cred-1',
				appId: 'integriq',
				scheme: 'github',
				payload: $body,
				headers: ['X-Hub-Signature-256' => self::hubSignature(body: $body)]
			)
		);
		$this->assertSame('not inside a system operation', $this->auditLines()[0]['reason']);
	}

	public function testUnknownSchemeIsRefused(): void {
		$this->assertFalse(
			$this->service()->verifyWebhookSignature(credentialId: 'cred-1', appId: 'integriq', scheme: 'plain', payload: '{}', headers: [])
		);
		$this->assertSame('unknown signature scheme', $this->auditLines()[0]['reason']);
	}

	public function testProxyCredentialIsNotUsedForAWebhook(): void {
		$body = '{}';
		$this->assertFalse(
			$this->service(credential: ['provider' => 'github', 'allowedApps' => ['integriq']])->verifyWebhookSignature(
				credentialId: 'cred-1',
				appId: 'integriq',
				scheme: 'github',
				payload: $body,
				headers: ['X-Hub-Signature-256' => self::hubSignature(body: $body)]
			)
		);
		$this->assertSame('a proxy credential is not used to verify a webhook', $this->auditLines()[0]['reason']);
	}

	public function testBackgroundResolveWorksForTheAllowedAppAsTheOwner(): void {
		$secret = $this->service()->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'issue-tracker-poll');

		$this->assertSame(self::SECRET, $secret);
		$this->assertSame(
			[[
				'credential' => 'cred-1',
				'purpose' => 'issue-tracker-poll',
				'app' => 'integriq',
				'actingIdentity' => 'admin',
				'result' => 'resolved',
				'reason' => '',
			]],
			$this->auditLines()
		);
		$this->assertSecretNotLogged();
	}

	public function testBackgroundResolveOfAnOrganisationCredentialActsAsTheOrganisation(): void {
		$service = $this->service(
			credential: ['provider' => 'generic-apikey', 'allowedApps' => ['integriq'], 'scope' => 'organisation', 'organisation' => 'org-1']
		);

		$this->assertSame(self::SECRET, $service->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'sync'));
		$this->assertSame('organisation:org-1', $this->auditLines()[0]['actingIdentity']);
	}

	public function testBackgroundResolveIsRefusedForAnotherApp(): void {
		try {
			$this->service()->resolveForSystemOperation(credentialId: 'cred-1', appId: 'pipelinq', purpose: 'poll');
			$this->fail('Another app must be refused.');
		} catch (CredentialAccessDeniedException $exception) {
			$this->assertSame('Request not permitted', $exception->getMessage());
		}

		$this->assertSame(['refused', 'app not in allowedApps'], [$this->auditLines()[0]['result'], $this->auditLines()[0]['reason']]);
	}

	public function testBackgroundResolveIsRefusedOutsideASystemOperation(): void {
		$this->inSystemOperation = false;

		$this->expectException(CredentialAccessDeniedException::class);
		try {
			$this->service()->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'poll');
		} finally {
			$this->assertSame('not inside a system operation', $this->auditLines()[0]['reason']);
		}
	}

	public function testBackgroundResolveIsRefusedWithASession(): void {
		$this->sessionUser = $this->createMock(IUser::class);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->service()->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'poll');
	}

	public function testBackgroundResolveIsRefusedForADisabledOwner(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->service(ownerEnabled: false)->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'poll');
	}

	public function testBackgroundResolveOfAProxyCredentialAnswersNull(): void {
		$service = $this->service(credential: ['provider' => 'github', 'allowedApps' => ['integriq']]);

		$this->assertNull($service->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'poll'));
		$this->assertSame('proxy credential, not resolved', $this->auditLines()[0]['result']);
	}

	public function testRealSystemOperationScopeAdmitsOnlyInsideRun(): void {
		$this->inSystemOperation = null;
		$service = $this->service();

		$this->assertSame(
			self::SECRET,
			SystemOperationContext::run(static fn (): ?string => $service->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'poll'))
		);

		$this->expectException(CredentialAccessDeniedException::class);
		$service->resolveForSystemOperation(credentialId: 'cred-1', appId: 'integriq', purpose: 'poll');
	}
}//end class
