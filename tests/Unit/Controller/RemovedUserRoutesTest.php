<?php

/**
 * The account self-service routes under /api/user/me/ are not served.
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

use OCA\OpenRegister\Controller\UserController;
use PHPUnit\Framework\TestCase;

/**
 * Password, avatar, token, export, notification, activity and deactivation
 * actions belong to Nextcloud's own personal settings. A route that is not
 * declared answers 404 from the router, so the declaration is the fact tested.
 *
 * @spec openspec/specs/profile-actions/spec.md#requirement-the-removed-self-service-routes-must-not-be-served
 */
class RemovedUserRoutesTest extends TestCase {

	/**
	 * The controller actions that served the removed routes.
	 */
	private const REMOVED_ACTIONS = [
		'changePassword',
		'uploadAvatar',
		'deleteAvatar',
		'exportData',
		'getNotificationPreferences',
		'updateNotificationPreferences',
		'getActivity',
		'listTokens',
		'createToken',
		'revokeToken',
		'requestDeactivation',
		'getDeactivationStatus',
		'cancelDeactivation',
	];

	/**
	 * The route declarations, as Nextcloud reads them (versioned aliases included).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function routes(): array {
		$declared = require dirname(__DIR__, 3) . '/appinfo/routes.php';
		return ($declared['routes'] ?? []);
	}

	/**
	 * No route, unversioned or versioned, lives under /api/user/me/.
	 *
	 * @return void
	 */
	public function testNoRouteIsDeclaredUnderUserMe(): void {
		$found = [];
		foreach ($this->routes() as $route) {
			$url = (string)($route['url'] ?? '');
			if (preg_match(pattern: '#^/api/(v\d+/)?user/me/#', subject: $url) === 1) {
				$found[] = ($route['verb'] ?? 'GET') . ' ' . $url;
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}

	/**
	 * No route points at a removed action.
	 *
	 * @return void
	 */
	public function testNoRouteNamesARemovedAction(): void {
		$found = [];
		foreach ($this->routes() as $route) {
			$name = (string)($route['name'] ?? '');
			foreach (self::REMOVED_ACTIONS as $action) {
				if ($name === 'user#' . $action) {
					$found[] = $name;
				}
			}
		}

		$this->assertSame(expected: [], actual: $found);
	}

	/**
	 * The controller no longer carries the removed actions.
	 *
	 * @return void
	 */
	public function testTheControllerHasNoRemovedAction(): void {
		$present = array_values(
			array: array_filter(
				array: self::REMOVED_ACTIONS,
				callback: static fn (string $action): bool => method_exists(object_or_class: UserController::class, method: $action)
			)
		);

		$this->assertSame(expected: [], actual: $present);
	}
}
