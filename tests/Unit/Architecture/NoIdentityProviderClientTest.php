<?php

/**
 * OpenRegister ships no OpenID Connect, SAML or LDAP client of its own.
 *
 * Sign-in belongs to Nextcloud and its user backends. A client library, a
 * client class or a raw LDAP call under `lib/` would mean OpenRegister signs
 * users in itself, so this test pins the absence.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scans the PHP sources under `lib/` for an identity provider client.
 */
final class NoIdentityProviderClientTest extends TestCase {

	/**
	 * Client libraries, client classes and raw calls that sign a user in against a provider.
	 */
	private const CLIENTS = '~\b(?:ldap_(?:connect|bind|search)\s*\(|Jumbojett\\\\|OpenIDConnectClient|SimpleSAML|OneLogin\\\\Saml2|LightSaml|SAML2\\\\|Laminas\\\\Ldap|Symfony\\\\Component\\\\Ldap|League\\\\OAuth2\\\\Client)~i';

	/**
	 * No source under lib/ names or calls an OpenID Connect, SAML or LDAP client.
	 *
	 * @return void
	 */
	public function testNoIdentityProviderClientShipsInLib(): void {
		$root  = dirname(__DIR__, 3).'/lib';
		$found = [];
		$files = 0;

		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$files++;
			$source = (string) file_get_contents($file->getPathname());
			if (preg_match(self::CLIENTS, $source, $match) === 1) {
				$found[] = substr($file->getPathname(), strlen($root) + 1).' ('.$match[0].')';
			}
		}

		$this->assertGreaterThan(100, $files, 'lib/ was not scanned');
		$this->assertSame([], $found, 'an identity provider client ships in lib/');
	}//end testNoIdentityProviderClientShipsInLib()

	/**
	 * The pattern recognises the clients it is meant to catch.
	 *
	 * @return void
	 */
	public function testThePatternRecognisesAClient(): void {
		$this->assertSame(1, preg_match(self::CLIENTS, 'use Jumbojett\OpenIDConnectClient;'));
		$this->assertSame(1, preg_match(self::CLIENTS, '$link = ldap_connect($host);'));
		$this->assertSame(1, preg_match(self::CLIENTS, 'new \SimpleSAML\Auth\Simple($id);'));
		$this->assertSame(0, preg_match(self::CLIENTS, 'private IUserManager $users;'));
	}//end testThePatternRecognisesAClient()
}//end class
