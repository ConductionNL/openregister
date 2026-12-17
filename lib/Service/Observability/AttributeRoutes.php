<?php

/**
 * The routes OpenRegister declares with routing attributes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

use OCP\AppFramework\Http\Attribute\Route as RouteAttribute;
use ReflectionAttribute;
use ReflectionClass;

/**
 * Collects `#[FrontpageRoute]` / `#[ApiRoute]` routes the way Nextcloud's
 * Router::getAttributeRoutes() does: only files directly in lib/Controller/
 * named *Controller.php, in filesystem order, methods in declaration order.
 *
 * Readers of appinfo/routes.php put these in front of the file's own entries
 * (Nextcloud registers attribute routes first), so a route moved from
 * routes.php to an attribute stays visible to them.
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
final class AttributeRoutes {

	/**
	 * A file names a routing attribute only when it matches this.
	 *
	 * @var string
	 */
	private const NAMES_ATTRIBUTE = '/#\[\s*\\\\?(?:[A-Za-z0-9_]+\\\\)*(?:FrontpageRoute|ApiRoute|Route)\s*\(/';

	/**
	 * The attribute routes with their type and the file that declares them.
	 *
	 * @return list<array{type: string, source: string, route: array<string, mixed>}> The routes.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public static function found(): array {
		$files = glob(dirname(__DIR__, 2).'/Controller/*Controller.php');
		if ($files === false) {
			return [];
		}

		$found = [];
		foreach ($files as $file) {
			if (preg_match(self::NAMES_ATTRIBUTE, (string) file_get_contents($file)) !== 1) {
				continue;
			}

			$className = 'OCA\\OpenRegister\\Controller\\'.basename($file, '.php');
			if (class_exists($className) === false) {
				continue;
			}

			$class      = new ReflectionClass($className);
			$controller = lcfirst(substr($class->getShortName(), 0, -10));
			foreach ($class->getMethods() as $method) {
				foreach ($method->getAttributes(RouteAttribute::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
					$instance      = $attribute->newInstance();
					$route         = $instance->toArray();
					$route['name'] = $controller.'#'.$method->getName();
					$found[]       = ['type' => $instance->getType(), 'source' => 'lib/Controller/'.basename($file), 'route' => $route];
				}
			}
		}//end foreach

		return $found;
	}//end found()

	/**
	 * A routes.php declaration with the attribute routes in front of its own.
	 *
	 * @param array<string, mixed> $declared The value appinfo/routes.php returns.
	 *
	 * @return array<string, mixed> The declaration Nextcloud effectively registers.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public static function prepend(array $declared): array {
		$attributes = ['routes' => [], 'ocs' => []];
		foreach (self::found() as $found) {
			$attributes[$found['type']][] = $found['route'];
		}

		foreach ($attributes as $type => $routes) {
			if ($routes !== []) {
				$declared[$type] = array_merge($routes, ($declared[$type] ?? []));
			}
		}

		return $declared;
	}//end prepend()
}//end class
