<?php

declare(strict_types=1);

/**
 * The processing log has no write route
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

use OCA\OpenRegister\Controller\ProcessingLogController;
use OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * No user, an administrator included, can change or remove a processing-log
 * entry over the API: every declared route to the processing log reads, and
 * the controller has no action that writes.
 */
class ProcessingLogIsReadOnlyOverHttpTest extends TestCase {

	/**
	 * Every declared route to the processing log is a GET, and its routes exist.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-entries-cannot-be-modified-or-deleted-via-the-app
	 *
	 * @return void
	 */
	public function testEveryProcessingLogRouteOnlyReads(): void {
		$routes = [];
		foreach ((DeclaredRoutes::expanded()['routes'] ?? []) as $route) {
			$name = (string) ($route['name'] ?? '');
			$url  = (string) ($route['url'] ?? '');
			if (str_starts_with($name, 'processingLog#') === true || str_starts_with($url, '/api/avg/verwerkingen') === true) {
				$routes[$name] = strtoupper((string) ($route['verb'] ?? 'GET'));
			}
		}

		$this->assertArrayHasKey('processingLog#index', $routes, 'the log is listed');
		$this->assertSame(array_fill_keys(array_keys($routes), 'GET'), $routes, 'no route to the processing log writes');
	}//end testEveryProcessingLogRouteOnlyReads()

	/**
	 * The controller's public actions are the two reads, nothing that updates or deletes.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-entries-cannot-be-modified-or-deleted-via-the-app
	 *
	 * @return void
	 */
	public function testTheControllerHasNoWritingAction(): void {
		$actions = [];
		foreach ((new ReflectionClass(ProcessingLogController::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() === ProcessingLogController::class && $method->isConstructor() === false) {
				$actions[] = $method->getName();
			}
		}

		sort($actions);
		$this->assertSame(['index', 'involvedParty'], $actions);
	}//end testTheControllerHasNoWritingAction()
}//end class
