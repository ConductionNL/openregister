<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * InjectableSecretPath on its own: an admitted caller reads or matches an inject-only
 * secret, and every guard refuses before the secret is touched.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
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
use OCA\OpenRegister\Service\Credential\InjectableSecretPath;
use OCA\OpenRegister\Service\Credential\InjectableSecretRead;
use OCA\OpenRegister\Service\Credential\InjectableSecretStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\InjectableSecretWrites;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(InjectableSecretPath::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialProviderGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSecretReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialShareAdmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\AdmittedCredential::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWrites::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\ProviderCatalogue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialKind::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretStore::class)]
final class InjectableSecretPathTest extends TestCase {

	private const UUID = '00000000-0000-0000-0000-000000000000';

	private const INJECT_ONLY = ['kind' => 'secret', 'inject_only' => true];

	/** @var list<string> The logged refusal and warning messages. */
	private array $warnings = [];

	public function testAnAdmittedAppReadsTheStoredInjectOnlySecret(): void {
		$path = $this->path(provider: self::INJECT_ONLY);

		$this->assertSame('S3CRET', $path->secret(request: $this->request(appId: 'spectr')));
	}

	public function testAProxyCredentialYieldsNoSecret(): void {
		$path = $this->path(provider: null);

		$this->assertNull($path->secret(request: $this->request(appId: 'spectr')));
	}

	public function testAnAppTheCredentialDoesNotAllowIsRefused(): void {
		$path = $this->path(provider: self::INJECT_ONLY);

		$this->assertRefused(
			reason: 'not in allowedApps',
			call: fn () => $path->secret(request: $this->request(appId: 'other-app'))
		);
	}

	public function testAMatchingCandidateIsValidAndAnotherIsInvalid(): void {
		$path = $this->path(provider: self::INJECT_ONLY);

		$seen  = [];
		$valid = $path->match(
			credentialId: self::UUID,
			appId: 'spectr',
			actingUserId: 'alice',
			matches: function (string $stored) use (&$seen): bool {
				$seen[] = $stored;
				return $stored === 'S3CRET';
			}
		);
		$invalid = $path->match(credentialId: self::UUID, appId: 'spectr', actingUserId: 'alice', matches: fn (string $stored): bool => false);

		$this->assertSame('valid', $valid);
		$this->assertSame('invalid', $invalid);
		$this->assertSame(['S3CRET'], $seen);
	}

	public function testAMatchOnAProxyCredentialIsRefusedWithoutReadingASecret(): void {
		$path = $this->path(provider: null);

		$answer = $path->match(
			credentialId: self::UUID,
			appId: 'spectr',
			actingUserId: 'alice',
			matches: function (): bool {
				$this->fail('A proxy credential must not reach the matcher.');
			}
		);

		$this->assertSame('refused: not an inject-only credential', $answer);
	}

	private function assertRefused(string $reason, callable $call): void {
		try {
			$call();
			$this->fail('The inject-only path admitted a request it should refuse.');
		} catch (CredentialAccessDeniedException $denied) {
			$this->assertSame('Request not permitted', $denied->getMessage());
		}

		$this->assertStringContainsString($reason, implode("\n", $this->warnings));
	}

	private function request(string $appId): InjectableSecretRequest {
		return new InjectableSecretRequest(credentialId: self::UUID, appId: $appId, actingUserId: 'alice');
	}

	/**
	 * The inject-only paths over alice's sessionless credential.
	 *
	 * @param array<string, mixed>|null $provider A catalogue entry, or null for the real catalogue's doffin proxy entry.
	 *
	 * @return InjectableSecretPath
	 */
	private function path(?array $provider): InjectableSecretPath {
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

		$this->warnings = [];
		$logger         = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);
		$sources    = new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue);
		$principals = new CredentialPrincipals(userSession: $userSession, organisationService: $this->createMock(OrganisationService::class));
		$outbound   = new CredentialOutbound(clientService: $this->createMock(IClientService::class), logger: $logger);

		return new InjectableSecretPath(
			admission: new CredentialAdmission(
				lookup: new CredentialLookup(objectService: $objectService, logger: $logger),
				shares: new CredentialShareAdmission(principals: $principals, sessionUser: null),
			),
			providers: new CredentialProviderGuard(sources: $sources, outbound: $outbound),
			secrets: new CredentialSecretReader(sources: $sources, outbound: $outbound),
			store: new InjectableSecretStore(
				reads: new InjectableSecretRead(sources: $sources, outbound: $outbound),
				writes: new InjectableSecretWrites(writer: null, logger: $logger),
			),
		);
	}
}
