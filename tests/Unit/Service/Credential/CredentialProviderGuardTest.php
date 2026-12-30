<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Guards 2 and 3 of the credential broker, on their own: the allowed app, the
 * catalogue provider, and an admitted declared provider usable only by its app.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialKind;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialProviderGuard;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(CredentialProviderGuard::class)]
#[UsesClass(CredentialKind::class)]
#[UsesClass(CredentialSources::class)]
#[UsesClass(CredentialOutbound::class)]
final class CredentialProviderGuardTest extends TestCase {

	/** @var ProviderCatalogue&MockObject The reviewed catalogue. */
	private ProviderCatalogue&MockObject $catalogue;

	/** @var DeclaredProviderResolver&MockObject The declaration admission. */
	private DeclaredProviderResolver&MockObject $declared;

	/** @var LoggerInterface&MockObject Where refusals are logged. */
	private LoggerInterface&MockObject $logger;

	/** @var list<string> The logged refusal reasons. */
	private array $refusals = [];

	private function guard(bool $declarations = true): CredentialProviderGuard {
		$this->catalogue = $this->createMock(ProviderCatalogue::class);
		$this->declared  = $this->createMock(DeclaredProviderResolver::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->logger->method('warning')->willReturnCallback(
			function (string $message, array $context): void {
				$this->assertSame(['credential' => 'c-1'], $context);
				$this->refusals[] = $message;
			}
		);

		$declared = null;
		if ($declarations === true) {
			$declared = $this->declared;
		}

		return new CredentialProviderGuard(
			sources: new CredentialSources(
				objectService: $this->createMock(ObjectOperationsInterface::class),
				credentialStore: $this->createMock(CredentialStore::class),
				catalogue: $this->catalogue,
				declared: $declared,
			),
			outbound: new CredentialOutbound(clientService: $this->createMock(IClientService::class), logger: $this->logger),
		);
	}

	private function refused(callable $call): string {
		try {
			$call();
		} catch (CredentialAccessDeniedException $denied) {
			$this->assertSame('Request not permitted', $denied->getMessage());
			$this->assertCount(1, $this->refusals);

			return $this->refusals[0];
		}

		$this->fail('The guard admitted what it should refuse.');
	}

	public function testAnAllowedAppPassesAndAnyOtherIsRefused(): void {
		$guard = $this->guard();
		$guard->assertAppAllowed(data: ['allowedApps' => ['opencatalogi', 'pipelinq']], appId: 'pipelinq', credentialId: 'c-1');
		$this->assertSame([], $this->refusals);

		$reason = $this->refused(fn () => $guard->assertAppAllowed(data: ['allowedApps' => ['opencatalogi']], appId: 'pipelinq', credentialId: 'c-1'));
		$this->assertStringContainsString('app "pipelinq" not in allowedApps', $reason);
	}

	public function testAMissingOrMalformedAllowListRefusesEveryApp(): void {
		$guard = $this->guard();
		$this->refused(fn () => $guard->assertAppAllowed(data: ['allowedApps' => 'pipelinq'], appId: 'pipelinq', credentialId: 'c-1'));
		$this->refusals = [];
		$this->refused(fn () => $guard->assertAppAllowed(data: [], appId: 'pipelinq', credentialId: 'c-1'));
	}

	public function testTheCatalogueWinsBeforeAnyDeclarationIsAsked(): void {
		$guard = $this->guard();
		$this->catalogue->method('get')->with('github')->willReturn(['kind' => 'client-credentials', 'inject_only' => false]);
		$this->declared->expects($this->never())->method('isDeclaredIdentifier');

		$this->assertSame(['kind' => 'client-credentials', 'inject_only' => false], $guard->provider(data: ['provider' => 'github'], credentialId: 'c-1'));
		$this->assertSame('client-credentials', $guard->kindOf(data: ['provider' => 'github'], credentialId: 'c-1')->kind);
	}

	public function testAnUnknownProviderIsRefusedWithOrWithoutDeclarations(): void {
		$guard = $this->guard();
		$this->catalogue->method('get')->willReturn(null);
		$this->declared->method('isDeclaredIdentifier')->willReturn(false);
		$reason = $this->refused(fn () => $guard->provider(data: ['provider' => 'nope'], credentialId: 'c-1'));
		$this->assertStringContainsString('unknown provider "nope"', $reason);

		$this->refusals = [];
		$none = $this->guard(declarations: false);
		$this->catalogue->method('get')->willReturn(null);
		$this->refused(fn () => $none->provider(data: ['provider' => 'app:x'], credentialId: 'c-1'));
	}

	public function testAnAdmittedDeclarationServesOnlyItsDeclaringApp(): void {
		$entry = ['kind' => 'api-key', 'inject_only' => true];
		$guard = $this->guard();
		$this->catalogue->method('get')->willReturn(null);
		$this->declared->method('isDeclaredIdentifier')->willReturn(true);
		$state = ['status' => 'admitted', 'origin' => 'pipelinq', 'lane' => 'app', 'entry' => $entry];
		$this->declared->method('resolve')->with('pipelinq:crm')->willReturn($state);

		$this->assertSame($entry, $guard->provider(data: ['provider' => 'pipelinq:crm', 'allowedApps' => ['pipelinq']], credentialId: 'c-1'));

		$shared = ['provider' => 'pipelinq:crm', 'allowedApps' => ['pipelinq', 'opencatalogi']];
		$reason = $this->refused(fn () => $guard->provider(data: $shared, credentialId: 'c-1'));
		$this->assertStringContainsString('usable only by its declaring app', $reason);
	}

	public function testADeclarationThatIsNotAdmittedIsRefusedWithItsStatus(): void {
		$guard = $this->guard();
		$this->catalogue->method('get')->willReturn(null);
		$this->declared->method('isDeclaredIdentifier')->willReturn(true);
		$this->declared->method('resolve')->willReturn(['status' => 'pending', 'origin' => 'pipelinq', 'lane' => '', 'entry' => null]);

		$reason = $this->refused(fn () => $guard->provider(data: ['provider' => 'pipelinq:crm', 'allowedApps' => ['pipelinq']], credentialId: 'c-1'));
		$this->assertStringContainsString('is not admitted (pending)', $reason);
	}
}
