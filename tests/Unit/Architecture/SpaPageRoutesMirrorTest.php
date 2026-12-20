<?php

declare(strict_types=1);

/**
 * The backend page routes and UiController name the same SPA pages
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Controller\UiController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A bookmark, a shared link or a browser refresh on any SPA page lands on a
 * backend `ui#...` route, so every such route must resolve to a UiController
 * method (which serves the SPA shell, see UiControllerGoldenTest), and every
 * UiController page method must be reachable by a route.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#scenario-backend-page-routes-mirror-frontend-spa-routes
 */
class SpaPageRoutesMirrorTest extends TestCase {

	/**
	 * The route entries of appinfo/routes.php that target the ui controller.
	 *
	 * @return array<string, string> Route action name => URL.
	 */
	private static function uiRoutes(): array {
		$routes = require dirname(__DIR__, 3) . '/appinfo/routes.php';
		self::assertIsArray($routes);
		$found = [];
		foreach ($routes['routes'] as $route) {
			if (str_starts_with((string) $route['name'], 'ui#') === true) {
				$found[substr((string) $route['name'], 3)] = (string) $route['url'];
			}
		}

		return $found;
	}//end uiRoutes()

	/**
	 * The public methods UiController declares itself.
	 *
	 * @return list<string>
	 */
	private static function pageMethods(): array {
		$names = [];
		foreach ((new ReflectionClass(UiController::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() === UiController::class && $method->isConstructor() === false) {
				$names[] = $method->getName();
			}
		}

		return $names;
	}//end pageMethods()

	/**
	 * Test.
	 *
	 * @return void
	 */
	public function testEveryUiRouteResolvesToAPageMethod(): void {
		$routes = self::uiRoutes();
		$this->assertNotEmpty($routes);
		foreach (array_keys($routes) as $action) {
			$this->assertContains($action, self::pageMethods(), 'ui#' . $action . ' has no UiController method');
		}
	}//end testEveryUiRouteResolvesToAPageMethod()

	/**
	 * Test.
	 *
	 * @return void
	 */
	public function testEveryPageMethodIsReachableByARoute(): void {
		$actions = array_keys(self::uiRoutes());
		foreach (self::pageMethods() as $method) {
			$this->assertContains($method, $actions, 'UiController::' . $method . ' has no route');
		}
	}//end testEveryPageMethodIsReachableByARoute()

	/**
	 * Test.
	 *
	 * @return void
	 */
	public function testTheDetailPagesTakeTheirIdentifierFromThePath(): void {
		$routes = self::uiRoutes();
		$this->assertSame('/registers/{id}', $routes['registersDetails']);
		$this->assertSame('/schemas/{id}', $routes['schemasDetails']);
	}//end testTheDetailPagesTakeTheirIdentifierFromThePath()
}//end class
