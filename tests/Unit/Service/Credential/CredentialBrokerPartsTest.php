<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CredentialGuardParts and CredentialBrokerParts: the guards of one call see the
 * session user only when they may, and the parts built over them work end to end.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest;
use OCA\OpenRegister\Service\Credential\CredentialBrokerParts;
use OCA\OpenRegister\Service\Credential\CredentialGuardParts;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialPrincipals;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\Http\Client\IClientService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(CredentialGuardParts::class)]
#[CoversClass(CredentialBrokerParts::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmissionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialPrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialKind::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialProviderGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSecretReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialShareAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableAdmission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\InjectableSecretWrites::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
final class CredentialBrokerPartsTest extends TestCase {

	private const UUID = '00000000-0000-0000-0000-000000000000';

	/** @var IUserSession&MockObject The session the guards may or may not see. */
	private IUserSession&MockObject $userSession;

	/** @var CredentialSources The store, vault and catalogue. */
	private CredentialSources $sources;

	/** @var CredentialPrincipals The session the guards read through. */
	private CredentialPrincipals $principals;

	/** @var CredentialOutbound The client and logger. */
	private CredentialOutbound $outbound;

	protected function setUp(): void {
		$credential = new ObjectEntity();
		$credential->setUuid(self::UUID);
		$credential->setOwner('alice');
		$credential->setObject(
			[
				'name' => 'Webhook signing secret',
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

		$catalogue = $this->createMock(ProviderCatalogue::class);
		$catalogue->method('get')->willReturn(['kind' => 'secret', 'inject_only' => true]);

		$this->userSession = $this->createMock(IUserSession::class);
		$this->sources     = new CredentialSources(objectService: $objectService, credentialStore: $store, catalogue: $catalogue);
		$this->principals  = new CredentialPrincipals(userSession: $this->userSession, organisationService: $this->createMock(OrganisationService::class));
		$this->outbound    = new CredentialOutbound(
			clientService: $this->createMock(IClientService::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	public function testTheGuardsSeeTheSessionUserOutsideABackgroundCall(): void {
		$this->userSession->expects($this->once())->method('getUser')->willReturn(null);

		$this->guards(ignoreSession: false)->admission();
	}

	public function testTheGuardsNeverAskForTheSessionInsideABackgroundCall(): void {
		$this->userSession->expects($this->never())->method('getUser');

		$admission = $this->guards(ignoreSession: true)->admission();

		$this->assertSame(
			self::UUID,
			$admission->credentialUuid(ask: new CredentialAdmissionRequest(credentialId: self::UUID, actingUserId: 'alice'))
		);
	}

	public function testASignedInOtherUserIsNotAdmittedToAlicesCredential(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$this->userSession->method('getUser')->willReturn($bob);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->parts(ignoreSession: false)->injectablePath()->secret(
			request: new InjectableSecretRequest(credentialId: self::UUID, appId: 'spectr', actingUserId: 'alice')
		);
	}

	public function testTheInjectablePathReadsTheStoredSecretForAnAdmittedApp(): void {
		$path = $this->parts(ignoreSession: true)->injectablePath();

		$this->assertSame(
			'S3CRET',
			$path->secret(request: new InjectableSecretRequest(credentialId: self::UUID, appId: 'spectr', actingUserId: 'alice'))
		);
	}

	public function testTheRecordsNameTheCredentialsProvider(): void {
		$this->assertSame('doffin', $this->parts(ignoreSession: true)->records()->providerOf(credentialId: self::UUID));
	}

	public function testAnHmacMatchWithoutAnIdentityIsRefusedWithoutThrowing(): void {
		$answer = $this->guards(ignoreSession: true)->matchInjectOnly(
			credentialId: self::UUID,
			appId: 'spectr',
			actingUserId: '  ',
			matches: function (): bool {
				$this->fail('An empty identity must not reach the matcher.');
			}
		);

		$this->assertSame('refused: ' . CredentialAccessDeniedException::class, $answer);
	}

	public function testAnHmacMatchOfTheStoredSecretIsValid(): void {
		$answer = $this->guards(ignoreSession: true)->matchInjectOnly(
			credentialId: self::UUID,
			appId: 'spectr',
			actingUserId: 'alice',
			matches: fn (string $stored): bool => $stored === 'S3CRET'
		);

		$this->assertSame('valid', $answer);
	}

	public function testARefusalThrowsTheStaticAnswer(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Request not permitted');

		$this->guards(ignoreSession: true)->refuse(reason: 'a test refusal', credentialId: self::UUID);
	}

	private function guards(bool $ignoreSession): CredentialGuardParts {
		return new CredentialGuardParts(
			sources: $this->sources,
			principals: $this->principals,
			outbound: $this->outbound,
			ignoreSession: $ignoreSession
		);
	}

	private function parts(bool $ignoreSession): CredentialBrokerParts {
		return new CredentialBrokerParts(
			guards: $this->guards(ignoreSession: $ignoreSession),
			sources: $this->sources,
			principals: $this->principals,
			outbound: $this->outbound
		);
	}
}
