<?php

/**
 * The app's own user routes (/api/user/me, its sub-routes, login, logout) are not served.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * Sign-in, the profile and account self-service belong to Nextcloud. A route
 * that is not declared answers 404 from the router, so the declaration is the
 * fact tested.
 *
 * @spec openspec/specs/profile-actions/spec.md#requirement-the-removed-user-routes-must-not-be-served
 */
class RemovedUserRoutesTest extends TestCase {

	/**
	 * The route declarations, as Nextcloud reads them (versioned aliases included).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function routes(): array {
		$declared = \OCA\OpenRegister\Middleware\Support\ApiPathAliases::expanded(routes: require dirname(__DIR__, 3) . '/appinfo/routes.php');
		return ($declared['routes'] ?? []);
	}

	/**
	 * No route, unversioned or versioned, serves /api/user/me, its sub-routes, login or logout.
	 *
	 * @return void
	 */
	public function testNoUserRouteIsDeclared(): void {
		$found = [];
		foreach ($this->routes() as $route) {
			$url = (string)($route['url'] ?? '');
			if (preg_match(pattern: '#^/api/(v\d+/)?user/(me(/.*)?|login|logout)$#', subject: $url) === 1) {
				$found[] = ($route['verb'] ?? 'GET') . ' ' . $url;
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}

	/**
	 * No route names the user controller.
	 *
	 * @return void
	 */
	public function testNoRouteNamesTheUserController(): void {
		$found = [];
		foreach ($this->routes() as $route) {
			$name = (string)($route['name'] ?? '');
			if (str_starts_with(haystack: $name, needle: 'user#') === true) {
				$found[] = $name;
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}

	/**
	 * The user controller is gone.
	 *
	 * @return void
	 */
	public function testTheUserControllerDoesNotExist(): void {
		$this->assertFalse(condition: class_exists(class: 'OCA\\OpenRegister\\Controller\\UserController'));
	}
}
