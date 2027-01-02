<?php

/**
 * CredentialProviderListings: the provider picker's entries from the catalogue and declared providers.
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
 * @spec exclude Unit test of the credential provider listings (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialProviderListings;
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
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for CredentialProviderListings.
 */
class CredentialProviderListingsTest extends TestCase {

	/**
	 * The listings over these catalogue entries, declared listings and translator.
	 *
	 * @param array      $catalogue The catalogue's entries.
	 * @param array|null $declared  The declared listings, or null for no resolver.
	 * @param IL10N|null $l10n      The translator.
	 *
	 * @return CredentialProviderListings
	 */
	private function listings(array $catalogue, ?array $declared=null, ?IL10N $l10n=null): CredentialProviderListings {
		$catalogueMock = $this->createMock(ProviderCatalogueInterface::class);
		$catalogueMock->method('all')->willReturn($catalogue);
		$resolver = null;
		if ($declared !== null) {
			$resolver = $this->createMock(DeclaredProviderResolver::class);
			$resolver->method('listing')->willReturn($declared);
		}
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		return new CredentialProviderListings(
			services: new CredentialControllerServices(
				session: $blank(ControllerSession::class),
				vault: new CredentialVault(
					store: new CredentialVaultStore(
						objectService: $this->createMock(ObjectOperationsInterface::class),
						credentialStore: $this->createMock(CredentialStore::class)
					),
					providers: new CredentialVaultProviders(
						catalogue: new CredentialVaultCatalogue(
							catalogue: $catalogueMock,
							broker: $blank(CredentialBrokerService::class)
						),
						declared: $resolver
					)
				),
				tokens: $blank(CredentialTokens::class),
				platform: new CredentialPlatform(l10n: $l10n)
			)
		);
	}

	/**
	 * A full catalogue entry lists with its kind, base-url need, preview flag and icon.
	 *
	 * @return void
	 */
	public function testACatalogueEntry(): void {
		$entry = [
			'identifier' => 'github',
			'title' => ' GitHub ',
			'kind' => 'oauth2-token-set',
			'baseUrlFrom' => 'instance',
			'preview' => true,
			'icon' => 'M12 2L2 7l10 5 10-5-10-5z',
		];
		$this->assertSame(
			[
				[
					'identifier' => 'github',
					'title' => 'GitHub',
					'kind' => 'oauth2-token-set',
					'requiresInstanceBaseUrl' => true,
					'preview' => true,
					'origin' => 'catalogue',
					'status' => DeclaredProviderResolver::STATUS_ADMITTED,
					'icon' => 'M12 2L2 7l10 5 10-5-10-5z',
				],
			],
			$this->listings([$entry])->all()
		);
	}

	/**
	 * Defaults: the identifier as title, secret kind, no base url, no preview, no icon.
	 *
	 * @return void
	 */
	public function testCatalogueDefaults(): void {
		$listed = $this->listings([['identifier' => 'plain', 'kind' => 'magic', 'preview' => 'yes', 'baseUrlFrom' => ' ']])->all()[0];
		$this->assertSame('plain', $listed['title']);
		$this->assertSame('secret', $listed['kind']);
		$this->assertFalse($listed['requiresInstanceBaseUrl']);
		$this->assertFalse($listed['preview']);
		$this->assertArrayNotHasKey('icon', $listed);
		$this->assertSame('client-credentials', $this->listings([['identifier' => 'x', 'kind' => ' client-credentials ']])->all()[0]['kind']);
	}

	/**
	 * Entries without an identifier, or that are not arrays, are skipped.
	 *
	 * @return void
	 */
	public function testUnusableCatalogueEntriesAreSkipped(): void {
		$this->assertSame(['ok'], array_column($this->listings([['title' => 'no id'], 'junk', ['identifier' => ''], ['identifier' => 'ok']])->all(), 'identifier'));
	}

	/**
	 * Only an SVG path-data icon is passed on; anything else (markup, a URL) is dropped.
	 *
	 * @return void
	 */
	public function testOnlyPathDataIconsPass(): void {
		foreach (['<svg onload=x>', 'https://x/icon.svg', 'Mx;alert(1)', 'M0 0h24"/><script>', 5] as $icon) {
			$this->assertArrayNotHasKey('icon', $this->listings([['identifier' => 'x', 'icon' => $icon]])->all()[0], json_encode($icon));
		}
		$this->assertSame('m0 0h24v24H0z', $this->listings([['identifier' => 'x', 'icon' => 'm0 0h24v24H0z']])->all()[0]['icon']);
	}

	/**
	 * A title is translated when a translator is wired.
	 *
	 * @return void
	 */
	public function testTheTitleIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')->with('Mail account')->willReturn('E-mailaccount');
		$this->assertSame('E-mailaccount', $this->listings([['identifier' => 'mail', 'title' => 'Mail account']], null, $l10n)->all()[0]['title']);
	}

	/**
	 * Declared providers follow the catalogue as secrets with their origin and status.
	 *
	 * @return void
	 */
	public function testDeclaredProvidersFollowTheCatalogue(): void {
		$declared = [['identifier' => 'app:key', 'title' => 'App key', 'origin' => 'myapp', 'status' => 'pending', 'extra' => 'dropped']];
		$this->assertSame(
			[
				'identifier' => 'app:key',
				'title' => 'App key',
				'kind' => 'secret',
				'requiresInstanceBaseUrl' => false,
				'preview' => false,
				'origin' => 'myapp',
				'status' => 'pending',
			],
			$this->listings([['identifier' => 'github']], $declared)->all()[1]
		);
		$this->assertCount(1, $this->listings([['identifier' => 'github']])->all());
	}
}
