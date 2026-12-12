<?php

/**
 * The lockout reset routes (/api/settings/security/unblock-ip, /unblock-user, /unblock) are not served.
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

use OCA\OpenRegister\Kernel\Contracts\Core\RequestSecurityInterface;
use OCA\OpenRegister\Service\SecurityService;
use PHPUnit\Framework\TestCase;

/**
 * The app keeps no login lockout of its own, so nothing is left for these
 * routes to clear. A route that is not declared answers 404 from the router,
 * so the declaration is the fact tested.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-subsystem-administration-dials
 */
class RemovedUnblockRoutesTest extends TestCase {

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
	 * No route, unversioned or versioned, serves an unblock path.
	 *
	 * @return void
	 */
	public function testNoUnblockRouteIsDeclared(): void {
		$found = [];
		foreach ($this->routes() as $route) {
			$url = (string)($route['url'] ?? '');
			if (preg_match(pattern: '#^/api/(v\d+/)?settings/security/unblock(-ip|-user)?$#', subject: $url) === 1) {
				$found[] = ($route['verb'] ?? 'GET') . ' ' . $url;
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}

	/**
	 * No route names the security settings controller, and the controller is gone.
	 *
	 * @return void
	 */
	public function testTheSecuritySettingsControllerIsGone(): void {
		$found = [];
		foreach ($this->routes() as $route) {
			$name = (string)($route['name'] ?? '');
			if (str_starts_with(haystack: $name, needle: 'Settings\\SecuritySettings#') === true) {
				$found[] = $name;
			}
		}

		$this->assertSame(expected: [], actual: $found);
		$this->assertFalse(condition: class_exists(class: 'OCA\\OpenRegister\\Controller\\Settings\\SecuritySettingsController'));
	}

	/**
	 * The request security contract no longer offers a lockout reset.
	 *
	 * @return void
	 */
	public function testTheContractOffersNoLockoutReset(): void {
		foreach ([RequestSecurityInterface::class, SecurityService::class] as $class) {
			$this->assertFalse(condition: method_exists($class, 'clearIpRateLimits'), message: $class);
			$this->assertFalse(condition: method_exists($class, 'clearUserRateLimits'), message: $class);
		}

		$this->assertFalse(condition: interface_exists(interface: 'OCA\\OpenRegister\\Service\\RateLimitResetInterface'));
	}
}
