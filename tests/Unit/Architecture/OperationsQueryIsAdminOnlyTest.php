<?php

/**
 * The admin query console is closed to everyone but administrators, and the
 * barrier is Nextcloud's middleware, not a line in the method body.
 *
 * A controller method without `#[NoAdminRequired]`, `#[PublicPage]` or their
 * docblock spellings is refused with 403 to a non-administrator before the
 * controller is constructed. This test pins that posture on both console
 * routes, so adding the attribute to make the console "work for a caseworker"
 * turns it red.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/admin-query-console/spec.md#scenario-a-caseworker-cannot-use-the-console
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Controller\OperationsQueryController;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Structural: the console routes keep the admin-only middleware posture.
 *
 */
#[CoversNothing]
class OperationsQueryIsAdminOnlyTest extends TestCase {

	/**
	 * The markers that would open a route to a non-administrator.
	 */
	private const OPENING_MARKERS = ['NoAdminRequired', 'PublicPage', 'SubAdminRequired'];

	/**
	 * Both console routes are declared and point at the controller.
	 *
	 * @return void
	 */
	public function testBothConsoleRoutesAreDeclared(): void {
		$declared = \OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes::expanded();
		$targets  = [];
		foreach (($declared['routes'] ?? []) as $route) {
			$targets[(string)($route['url'] ?? '')] = [(string)($route['name'] ?? ''), (string)($route['verb'] ?? 'GET')];
		}

		$this->assertSame(expected: ['operationsQuery#run', 'POST'], actual: ($targets['/api/operations/query'] ?? null));
		$this->assertSame(expected: ['operationsQuery#export', 'POST'], actual: ($targets['/api/operations/query/export'] ?? null));
	}//end testBothConsoleRoutesAreDeclared()

	/**
	 * Neither console method opens itself to a non-administrator, by attribute or docblock.
	 *
	 * @return void
	 */
	public function testNeitherConsoleMethodOpensItselfToANonAdministrator(): void {
		foreach (['run', 'export'] as $name) {
			$method = new ReflectionMethod(OperationsQueryController::class, $name);
			$this->assertTrue(condition: $method->isPublic(), message: $name);

			foreach ($method->getAttributes() as $attribute) {
				$short = substr(strrchr('\\' . $attribute->getName(), '\\'), 1);
				$this->assertNotContains(needle: $short, haystack: self::OPENING_MARKERS, message: $name . ' carries #[' . $short . ']');
			}

			$doc = (string)$method->getDocComment();
			foreach (self::OPENING_MARKERS as $marker) {
				$this->assertStringNotContainsString(needle: '@' . $marker, haystack: $doc, message: $name . ' carries @' . $marker);
			}
		}
	}//end testNeitherConsoleMethodOpensItselfToANonAdministrator()
}//end class
