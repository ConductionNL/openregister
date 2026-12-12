<?php

/**
 * A route whose body carries an `id` does not name a route parameter `id`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Nextcloud merges a JSON body over the route parameters, so a body `id` replaces
 * a `{id}` in the path. The time-tracker link reads its entry from the body's `id`;
 * with a `{id}` route the entry was looked up as the object and answered 404 (#1913).
 */
class BodyIdRouteParameterTest extends TestCase {

	/**
	 * The time-tracker link route (and its versioned mirror) names its object `{objectId}`.
	 *
	 * @return void
	 */
	public function testTheTimeTrackerLinkRouteDoesNotNameItsObjectId(): void {
		$declared = \OCA\OpenRegister\Middleware\Support\ApiPathAliases::expanded(routes: require dirname(path: __DIR__, levels: 3) . '/appinfo/routes.php');
		$urls     = [];
		foreach (($declared['routes'] ?? []) as $route) {
			if (($route['name'] ?? '') === 'timeTrackerLinks#link') {
				$urls[] = (string) $route['url'];
			}
		}

		$this->assertContains(needle: '/api/objects/{register}/{schema}/{objectId}/time-tracker', haystack: $urls);
		foreach ($urls as $url) {
			$this->assertStringEndsWith(suffix: '/{objectId}/time-tracker', string: $url);
		}
	}//end testTheTimeTrackerLinkRouteDoesNotNameItsObjectId()
}//end class
