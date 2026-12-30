<?php

/**
 * No HTTP route can create or modify an app's provider declaration.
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
 * @spec openspec/specs/app-declared-credential-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class DeclaredProviderRoutesTest extends TestCase {

	/**
	 * The declared providers are only listed over HTTP; the only writes under the providers prefix are the approval decisions.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#scenario-no-write-api-exists-for-declarations
	 *
	 * @return void
	 */
	public function testNoRouteWritesAProviderDeclaration(): void {
		$config = require dirname(__DIR__, 4) . '/appinfo/routes.php';

		$this->assertArrayNotHasKey('CredentialProviders', ($config['resources'] ?? []));
		$this->assertArrayNotHasKey('DeclaredCredentialProviders', ($config['resources'] ?? []));

		$declared = 0;
		$writes   = [];
		foreach ($config['routes'] as $route) {
			$url = (string) ($route['url'] ?? '');
			if (str_contains($url, 'credentials/providers') === false) {
				continue;
			}

			$verb = strtoupper((string) ($route['verb'] ?? 'GET'));
			if (str_starts_with((string) $route['name'], 'declaredCredentialProviders#') === true) {
				$declared++;
				$this->assertSame('GET', $verb, $route['name'] . ' must be read-only');
			}

			if ($verb !== 'GET') {
				$writes[] = $route['name'];
			}
		}

		$this->assertGreaterThan(0, $declared);
		$this->assertEqualsCanonicalizing(
			['credentialProviderApproval#approve', 'credentialProviderApproval#reject', 'credentialProviderApproval#revoke'],
			$writes
		);
	}//end testNoRouteWritesAProviderDeclaration()
}//end class
