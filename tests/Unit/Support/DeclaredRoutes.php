<?php

/**
 * OpenRegister DeclaredRoutes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Middleware\Support\ApiPathAliases;
use OCP\AppFramework\Http\Attribute\Route as RouteAttribute;
use ReflectionAttribute;
use ReflectionClass;

/**
 * The routes the app declares: routing attributes on lib/Controller/*Controller.php
 * plus appinfo/routes.php, in the order Nextcloud registers them.
 *
 * Tests that ask "is this route declared" read this instead of requiring
 * appinfo/routes.php, so a route moved to `#[FrontpageRoute]` stays visible to
 * them.
 */
final class DeclaredRoutes {

	/**
	 * Attribute routes the way OC\Route\Router::getAttributeRoutes() collects
	 * them: only files directly in lib/Controller/ named *Controller.php. The
	 * controller part of the name is lower-first, as routes.php spells it.
	 *
	 * @return list<array{type: string, source: string, route: array<string, mixed>}> The routes.
	 */
	public static function attributeRoutes(): array {
		$files = glob(dirname(__DIR__, 3) . '/lib/Controller/*Controller.php') ?: [];
		$found = [];
		foreach ($files as $file) {
			// Only a file that names a routing attribute can declare one.
			$named = preg_match('/#\[\s*\\\\?(?:[A-Za-z0-9_]+\\\\)*(?:FrontpageRoute|ApiRoute|Route)\s*\(/', (string) file_get_contents($file));
			if ($named !== 1) {
				continue;
			}

			$class = new ReflectionClass('OCA\\OpenRegister\\Controller\\' . basename($file, '.php'));
			foreach ($class->getMethods() as $method) {
				foreach ($method->getAttributes(RouteAttribute::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
					$instance      = $attribute->newInstance();
					$route         = $instance->toArray();
					$route['name'] = lcfirst(substr($class->getShortName(), 0, -10)) . '#' . $method->getName();
					$found[]       = ['type' => $instance->getType(), 'source' => 'lib/Controller/' . basename($file), 'route' => $route];
				}
			}
		}

		return $found;
	}//end attributeRoutes()

	/**
	 * The route table in the shape of appinfo/routes.php: the attribute routes
	 * first (Nextcloud registers them first), then the file's own entries.
	 *
	 * @return array<string, mixed> The table.
	 */
	public static function raw(): array {
		$declared   = require dirname(__DIR__, 3) . '/appinfo/routes.php';
		$attributes = ['routes' => [], 'ocs' => []];
		foreach (self::attributeRoutes() as $found) {
			$attributes[$found['type']][] = $found['route'];
		}

		foreach ($attributes as $type => $routes) {
			if ($routes !== []) {
				$declared[$type] = array_merge($routes, ($declared[$type] ?? []));
			}
		}

		return $declared;
	}//end raw()

	/**
	 * The route table with the versioned aliases unfolded, as
	 * ApiPathAliases::expanded() returns it for appinfo/routes.php.
	 *
	 * @return array<string, mixed> The table.
	 */
	public static function expanded(): array {
		return ApiPathAliases::expanded(routes: self::raw());
	}//end expanded()

	/**
	 * The declared routes, in declaration order, without their versioned aliases.
	 *
	 * @return array<int, array<string, mixed>> The routes.
	 */
	public static function unversioned(): array {
		$declared = self::expanded();

		return array_values(array_filter(
			($declared['routes'] ?? []),
			static fn (array $route): bool => str_starts_with('/' . ltrim((string)($route['url'] ?? ''), '/'), ApiPathAliases::VERSION_PREFIX . '/') === false
		));
	}//end unversioned()
}//end class
