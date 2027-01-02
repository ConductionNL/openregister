<?php

/**
 * CredentialProviderAdmission: which apps may use a provider, and when an edit widens it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the credential provider admission (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialProviderAdmission;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Controller\Support\CredentialVaultCatalogue;
use OCA\OpenRegister\Controller\Support\CredentialVaultProviders;
use OCA\OpenRegister\Controller\Support\CredentialVaultStore;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for CredentialProviderAdmission.
 */
class CredentialProviderAdmissionTest extends TestCase {

	/**
	 * An object of the class without running its constructor (an unused collaborator).
	 *
	 * @param class-string $class The class.
	 *
	 * @return object
	 */
	private function blank(string $class): object {
		$reflection = new ReflectionClass($class);
		if ($reflection->isInterface() === true) {
			return $this->createMock($class);
		}
		return $reflection->newInstanceWithoutConstructor();
	}

	/**
	 * The admission over a catalogue knowing $catalogued and an optional declared resolver.
	 *
	 * @param string[]                      $catalogued Provider ids the catalogue knows.
	 * @param DeclaredProviderResolver|null $declared   The declared-provider resolver.
	 *
	 * @return CredentialProviderAdmission
	 */
	private function admission(array $catalogued, ?DeclaredProviderResolver $declared): CredentialProviderAdmission {
		$catalogue = $this->createMock(ProviderCatalogueInterface::class);
		$catalogue->method('get')->willReturnCallback(
			static fn (string $id): ?array => in_array($id, $catalogued, true) ? ['id' => $id] : null
		);
		$vault = new CredentialVault(
			store: new CredentialVaultStore(
				objectService: $this->createMock(ObjectOperationsInterface::class),
				credentialStore: $this->blank(CredentialStore::class)
			),
			providers: new CredentialVaultProviders(
				catalogue: new CredentialVaultCatalogue(
					catalogue: $catalogue,
					broker: $this->blank(CredentialBrokerService::class)
				),
				declared: $declared
			)
		);
		$services = new CredentialControllerServices(
			session: $this->blank(ControllerSession::class),
			vault: $vault,
			tokens: $this->blank(CredentialTokens::class),
			platform: $this->blank(CredentialPlatform::class)
		);
		return new CredentialProviderAdmission(services: $services);
	}

	/**
	 * A declared resolver for $identifier with the given resolve() state and declaring app.
	 *
	 * @param string $identifier The declared provider id.
	 * @param array  $state      The resolve() result.
	 * @param string $origin     The declaring app.
	 *
	 * @return DeclaredProviderResolver
	 */
	private function declared(string $identifier, array $state, string $origin): DeclaredProviderResolver {
		$declared = $this->createMock(DeclaredProviderResolver::class);
		$declared->method('isDeclaredIdentifier')->willReturnCallback(static fn (string $id): bool => $id === $identifier);
		$declared->method('resolve')->willReturn($state);
		$declared->method('declaringApp')->willReturnCallback(static fn (string $id): string => $id === $identifier ? $origin : '');
		return $declared;
	}

	/**
	 * A catalogued provider keeps the requested allowed apps.
	 *
	 * @return void
	 */
	public function testACataloguedProviderKeepsTheAllowedApps(): void {
		$admission = $this->admission(catalogued: ['github'], declared: null);
		$this->assertSame(['a', 'b'], $admission->usableAllowedApps('github', ['a', 'b']));
	}

	/**
	 * An unknown provider is not usable, with or without a declared resolver.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderIsNotUsable(): void {
		$this->assertNull($this->admission(catalogued: [], declared: null)->usableAllowedApps('x', ['a']));
		$declared = $this->declared('decl', ['status' => DeclaredProviderResolver::STATUS_ADMITTED, 'origin' => 'app1'], 'app1');
		$this->assertNull($this->admission(catalogued: [], declared: $declared)->usableAllowedApps('x', ['a']));
	}

	/**
	 * An admitted declared provider is usable by its declaring app only.
	 *
	 * @return void
	 */
	public function testAnAdmittedDeclaredProviderIsLimitedToItsOrigin(): void {
		$declared = $this->declared('decl', ['status' => DeclaredProviderResolver::STATUS_ADMITTED, 'origin' => 'app1'], 'app1');
		$this->assertSame(['app1'], $this->admission(catalogued: [], declared: $declared)->usableAllowedApps('decl', ['a', 'b']));
	}

	/**
	 * A declared provider that is not admitted, or has no origin, is not usable.
	 *
	 * @return void
	 */
	public function testANonAdmittedDeclaredProviderIsNotUsable(): void {
		$pending = $this->declared('decl', ['status' => 'pending', 'origin' => 'app1'], 'app1');
		$this->assertNull($this->admission(catalogued: [], declared: $pending)->usableAllowedApps('decl', ['a']));
		$noOrigin = $this->declared('decl', ['status' => DeclaredProviderResolver::STATUS_ADMITTED, 'origin' => ''], '');
		$this->assertNull($this->admission(catalogued: [], declared: $noOrigin)->usableAllowedApps('decl', ['a']));
	}

	/**
	 * Adding an app other than the declaring one widens a declared provider.
	 *
	 * @return void
	 */
	public function testAddingAForeignAppWidensADeclaredProvider(): void {
		$admission = $this->admission(catalogued: [], declared: $this->declared('decl', [], 'app1'));
		$before = ['provider' => 'decl', 'allowedApps' => ['app1']];
		$this->assertTrue($admission->widensDeclaredProvider($before, ['allowedApps' => ['app1', 'app2']]));
	}

	/**
	 * Keeping, removing or re-adding the declaring app does not widen it.
	 *
	 * @return void
	 */
	public function testTheDeclaringAppOrRemovalsDoNotWiden(): void {
		$admission = $this->admission(catalogued: [], declared: $this->declared('decl', [], 'app1'));
		$this->assertFalse($admission->widensDeclaredProvider(['provider' => 'decl', 'allowedApps' => ['app2']], ['allowedApps' => ['app2', 'app1']]));
		$this->assertFalse($admission->widensDeclaredProvider(['provider' => 'decl', 'allowedApps' => ['app1', 'app2']], ['allowedApps' => ['app1']]));
		$this->assertFalse($admission->widensDeclaredProvider(['provider' => 'decl', 'allowedApps' => ['app2']], ['allowedApps' => ['app2', '', 7]]));
	}

	/**
	 * A catalogued provider, or no declared resolver at all, is never widened.
	 *
	 * @return void
	 */
	public function testNonDeclaredProvidersAreNeverWidened(): void {
		$after = ['allowedApps' => ['app1', 'app2', 'app3']];
		$catalogued = $this->admission(catalogued: ['decl'], declared: $this->declared('decl', [], 'app1'));
		$this->assertFalse($catalogued->widensDeclaredProvider(['provider' => 'decl', 'allowedApps' => []], $after));
		$noResolver = $this->admission(catalogued: [], declared: null);
		$this->assertFalse($noResolver->widensDeclaredProvider(['provider' => 'decl', 'allowedApps' => []], $after));
		$unknown = $this->admission(catalogued: [], declared: $this->declared('decl', [], 'app1'));
		$this->assertFalse($unknown->widensDeclaredProvider(['provider' => 'other', 'allowedApps' => []], $after));
	}
}
