<?php

/**
 * Scenario test: a leaf app's settings route resolves to the generic settings controller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md#scenario-leaf-controllers-resolve-to-generics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Bootstrap;
use OCA\OpenRegister\AppHost\Controller\GenericSettingsController;
use OCA\OpenRegister\AppHost\LeafAdoption;
use OCA\OpenRegister\AppHost\Routes;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

require_once __DIR__ . '/RecordingRegistrationContext.php';

/**
 * Follows `GET /apps/{appid}/api/settings` from the route table to the
 * controller Bootstrap::register() binds for the leaf app, and to its answer.
 */
class LeafControllersResolveToGenericsTest extends TestCase {

	/**
	 * The settings route of an adopted app dispatches to the generic settings
	 * controller, built for that app, which answers the standard settings payload.
	 *
	 * @return void
	 */
	public function testTheSettingsRouteOfALeafAppResolvesToTheGenericControllerAndItsPayload(): void {
		// The canonical route table names `settings#index` for GET /api/settings.
		$route = null;
		foreach (Routes::standard()['routes'] as $candidate) {
			if ($candidate['url'] === '/api/settings' && $candidate['verb'] === 'GET') {
				$route = $candidate;
			}
		}

		$this->assertNotNull(actual: $route, message: 'GET /api/settings is in the canonical route table');
		$this->assertSame(expected: 'settings#index', actual: $route['name']);

		// Nextcloud maps `settings#index` to {Namespace}\Controller\SettingsController::index().
		[$controllerName, $method] = explode(separator: '#', string: $route['name']);
		$leafClass = 'OCA\\PetStoreFixture\\Controller\\' . ucfirst(string: $controllerName) . 'Controller';

		$context = new RecordingRegistrationContext();
		Bootstrap::register(context: $context, adoption: new LeafAdoption(appId: 'petstore', options: ['namespace' => 'OCA\\PetStoreFixture']));

		$this->assertArrayHasKey(key: $leafClass, array: $context->factories, message: 'Bootstrap binds the leaf settings controller name');

		$settingsService = $this->createMock(originalClassName: AppHostSettingsService::class);
		$settingsService->method('getSettings')->willReturn(value: ['register' => 'register-uuid', 'isAdmin' => true, 'configured' => true]);
		$settingsService->method('featureSettings')->willReturn(value: ['features' => ['ai' => false]]);

		$request = $this->createMock(originalClassName: IRequest::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: static fn (string $id) => match ($id) {
				'OCP\\IRequest' => $request,
				AppHostSettingsService::class => $settingsService,
			}
		);

		$controller = $context->factories[$leafClass]($container);

		$this->assertInstanceOf(expected: GenericSettingsController::class, actual: $controller);
		$this->assertSame(
			expected: 'petstore',
			actual: (new ReflectionProperty(class: $controller, property: 'appName'))->getValue(object: $controller)
		);

		$response = $controller->$method();

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(
			expected: ['register' => 'register-uuid', 'isAdmin' => true, 'configured' => true, 'features' => ['ai' => false]],
			actual: $response->getData()
		);
	}//end testTheSettingsRouteOfALeafAppResolvesToTheGenericControllerAndItsPayload()
}//end class
