<?php

/**
 * No HTTP surface hands out a tenant's plaintext key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#scenario-no-rest-endpoint-surfaces-the-plaintext-key
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads every controller a route can reach for the tenant key.
 */
class TenantKeyNotExposedTest extends TestCase {

	/**
	 * Every PHP file under a Controller directory of lib/.
	 *
	 * @return array<string, string> Source by path.
	 */
	private static function controllerSources(): array {
		$lib     = realpath(__DIR__ . '/../../../lib');
		$sources = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			$path = $file->getPathname();
			if (str_ends_with($path, '.php') === true && str_contains($path, '/Controller/') === true) {
				$sources[$path] = (string)file_get_contents($path);
			}
		}

		return $sources;
	}//end controllerSources()

	public function testNoRestEndpointSurfacesThePlaintextKey(): void {
		$this->assertNotEmpty(DeclaredRoutes::unversioned(), 'the route table is read');

		$sources = self::controllerSources();
		$this->assertGreaterThan(50, count($sources), 'the controllers are found');

		foreach ($sources as $path => $source) {
			$this->assertStringNotContainsString('getCurrentTenantKey', $source, "{$path} reads the plaintext tenant key");
			$this->assertStringNotContainsString('TenantKeyService', $source, "{$path} depends on the tenant key service");
		}
	}
}//end class
