<?php

/**
 * Unit tests for CredentialProviderGuard: the allowed-app, provider and provider-kind guards.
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
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialProviderGuard;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\GitHubAppInstallationTokens;
use OCA\OpenRegister\Service\Credential\OutsideCustody;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The guards answer and refuse exactly as the broker's own private methods did.
 */
class CredentialProviderGuardTest extends TestCase {

	/**
	 * The provider catalogue.
	 *
	 * @var ProviderCatalogue&MockObject
	 */
	private ProviderCatalogue $catalogue;

	/**
	 * The logger a denial is written to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->catalogue = $this->createMock(ProviderCatalogue::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A guard over the catalogue and an optional declared-provider admission.
	 *
	 * @param DeclaredProviderResolver|null $declared The declared-provider admission.
	 *
	 * @return CredentialProviderGuard
	 */
	private function guard(?DeclaredProviderResolver $declared = null): CredentialProviderGuard {
		$sources = new CredentialSources(
			objectService: $this->createMock(ObjectOperationsInterface::class),
			credentialStore: $this->createMock(CredentialStore::class),
			catalogue: $this->catalogue,
			declared: $declared
		);

		return new CredentialProviderGuard(sources: $sources, logger: $this->logger);
	}//end guard()

	/**
	 * Expect a denial whose log line carries this reason.
	 *
	 * @param string $reason The logged reason.
	 *
	 * @return void
	 */
	private function expectDenial(string $reason): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => 'cred-1']
		);
		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Request not permitted');
	}//end expectDenial()

	/**
	 * An app in allowedApps passes without a log line.
	 *
	 * @return void
	 */
	public function testAllowedAppPasses(): void {
		$this->logger->expects($this->never())->method('warning');
		$this->guard()->assertAppAllowed(data: ['allowedApps' => ['pipelinq', 'dossiq']], appId: 'dossiq', credentialId: 'cred-1');
		$this->addToAssertionCount(1);
	}//end testAllowedAppPasses()

	/**
	 * An app not in allowedApps is refused with the static message.
	 *
	 * @return void
	 */
	public function testAppNotListedIsDenied(): void {
		$this->expectDenial(reason: 'app "hermiq" not in allowedApps');
		$this->guard()->assertAppAllowed(data: ['allowedApps' => ['dossiq']], appId: 'hermiq', credentialId: 'cred-1');
	}//end testAppNotListedIsDenied()

	/**
	 * A malformed allowedApps admits nobody.
	 *
	 * @return void
	 */
	public function testMalformedAllowedAppsIsDenied(): void {
		$this->expectDenial(reason: 'app "dossiq" not in allowedApps');
		$this->guard()->assertAppAllowed(data: ['allowedApps' => 'dossiq'], appId: 'dossiq', credentialId: 'cred-1');
	}//end testMalformedAllowedAppsIsDenied()

	/**
	 * A catalogue provider is returned as the catalogue has it.
	 *
	 * @return void
	 */
	public function testCatalogueProviderIsReturned(): void {
		$entry = ['identifier' => 'github', 'baseUrl' => 'https://api.github.com'];
		$this->catalogue->method('get')->with('github')->willReturn($entry);

		$this->assertSame($entry, $this->guard()->resolveProvider(data: ['provider' => 'github'], credentialId: 'cred-1'));
	}//end testCatalogueProviderIsReturned()

	/**
	 * A provider outside the catalogue, with no declared admission, is unknown.
	 *
	 * @return void
	 */
	public function testUnknownProviderIsDenied(): void {
		$this->catalogue->method('get')->willReturn(null);
		$this->expectDenial(reason: 'unknown provider "nowhere"');
		$this->guard()->resolveProvider(data: ['provider' => 'nowhere'], credentialId: 'cred-1');
	}//end testUnknownProviderIsDenied()

	/**
	 * An admitted declared provider is returned when the credential is its declaring app's alone.
	 *
	 * @return void
	 */
	public function testAdmittedDeclaredProviderIsReturned(): void {
		$this->catalogue->method('get')->willReturn(null);
		$entry    = ['identifier' => 'dossiq.zgw', 'baseUrl' => 'https://zgw.example'];
		$declared = $this->declared(state: ['entry' => $entry, 'status' => 'approved', 'origin' => 'dossiq']);

		$provider = $this->guard(declared: $declared)->resolveProvider(
			data: ['provider' => 'dossiq.zgw', 'allowedApps' => ['dossiq']],
			credentialId: 'cred-1'
		);

		$this->assertSame($entry, $provider);
	}//end testAdmittedDeclaredProviderIsReturned()

	/**
	 * A declared provider that is not admitted is refused with its status.
	 *
	 * @return void
	 */
	public function testDeclaredProviderNotAdmittedIsDenied(): void {
		$this->catalogue->method('get')->willReturn(null);
		$declared = $this->declared(state: ['entry' => null, 'status' => 'pending', 'origin' => 'dossiq']);

		$this->expectDenial(reason: 'declared provider "dossiq.zgw" is not admitted (pending)');
		$this->guard(declared: $declared)->resolveProvider(
			data: ['provider' => 'dossiq.zgw', 'allowedApps' => ['dossiq']],
			credentialId: 'cred-1'
		);
	}//end testDeclaredProviderNotAdmittedIsDenied()

	/**
	 * A declared provider shared with another app is refused.
	 *
	 * @return void
	 */
	public function testDeclaredProviderSharedWithAnotherAppIsDenied(): void {
		$this->catalogue->method('get')->willReturn(null);
		$declared = $this->declared(state: ['entry' => ['identifier' => 'dossiq.zgw'], 'status' => 'approved', 'origin' => 'dossiq']);

		$this->expectDenial(reason: 'declared provider "dossiq.zgw" is usable only by its declaring app');
		$this->guard(declared: $declared)->resolveProvider(
			data: ['provider' => 'dossiq.zgw', 'allowedApps' => ['dossiq', 'pipelinq']],
			credentialId: 'cred-1'
		);
	}//end testDeclaredProviderSharedWithAnotherAppIsDenied()

	/**
	 * Every known kind is answered as itself; anything else is the plain secret kind.
	 *
	 * @return void
	 */
	public function testKindOf(): void {
		$guard = $this->guard();
		$known = [
			CredentialProviderGuard::KIND_OAUTH2_SET,
			CredentialProviderGuard::KIND_CLIENT_CREDENTIALS,
			OutsideCustody::KIND,
			GitHubAppInstallationTokens::KIND,
		];
		foreach ($known as $kind) {
			$this->assertSame($kind, $guard->kindOf(provider: ['kind' => ' ' . $kind . ' ']));
		}

		$this->assertSame(CredentialProviderGuard::KIND_SECRET, $guard->kindOf(provider: ['kind' => 'something-else']));
		$this->assertSame(CredentialProviderGuard::KIND_SECRET, $guard->kindOf(provider: []));
	}//end testKindOf()

	/**
	 * Only a literal true marks a provider inject-only.
	 *
	 * @return void
	 */
	public function testIsInjectOnly(): void {
		$guard = $this->guard();
		$this->assertTrue($guard->isInjectOnly(provider: ['inject_only' => true]));
		$this->assertFalse($guard->isInjectOnly(provider: ['inject_only' => 'true']));
		$this->assertFalse($guard->isInjectOnly(provider: []));
	}//end testIsInjectOnly()

	/**
	 * Only the broker-rotated kinds keep their secret inside.
	 *
	 * @return void
	 */
	public function testSecretStaysInside(): void {
		$guard = $this->guard();
		$this->assertTrue($guard->secretStaysInside(kind: CredentialProviderGuard::KIND_OAUTH2_SET));
		$this->assertTrue($guard->secretStaysInside(kind: CredentialProviderGuard::KIND_CLIENT_CREDENTIALS));
		$this->assertFalse($guard->secretStaysInside(kind: CredentialProviderGuard::KIND_SECRET));
	}//end testSecretStaysInside()

	/**
	 * A declared-provider admission that knows the identifier and answers this state.
	 *
	 * @param array<string, mixed> $state The resolve() answer.
	 *
	 * @return DeclaredProviderResolver&MockObject
	 */
	private function declared(array $state): DeclaredProviderResolver {
		$declared = $this->createMock(DeclaredProviderResolver::class);
		$declared->method('isDeclaredIdentifier')->willReturn(true);
		$declared->method('resolve')->willReturn($state);

		return $declared;
	}//end declared()
}//end class
